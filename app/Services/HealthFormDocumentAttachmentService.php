<?php

namespace App\Services;

use App\Models\EmployeeHealthProfile;
use App\Models\HealthFormSubmission;
use App\Models\HealthProfile;
use App\Models\HealthProfileCorrectionRequest;
use Illuminate\Validation\ValidationException;

class HealthFormDocumentAttachmentService
{
    public function target(
        HealthProfile|EmployeeHealthProfile $profile,
        ?HealthProfileCorrectionRequest $request = null,
        ?bool $preferApproved = null
    ): ?HealthFormSubmission {
        $key = $profile instanceof EmployeeHealthProfile ? 'employee_health_profile_id' : 'health_profile_id';
        $query = HealthFormSubmission::query()->where($key, $profile->id)->where('user_id', $profile->user_id);
        if ($request?->health_form_submission_id) {
            $target = (clone $query)->whereKey($request->health_form_submission_id)->first();
            if (!$target || $target->status === HealthFormSubmission::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['documents' => 'The document correction is linked to a different Health Form. Refresh the record before uploading.']);
            }

            return $target;
        }

        $preferApproved ??= (bool) data_get($request?->metadata, 'was_already_issued')
            || filled($profile->verified_at)
            || in_array(strtolower(trim((string) $profile->clearance_status)), ['issued', 'fully cleared', 'approved', 'cleared'], true);
        if ($preferApproved) {
            return $query->whereIn('status', [HealthFormSubmission::STATUS_APPROVED, 'Approved'])
                ->whereNotNull('approved_at')->latest('submitted_at')->latest('id')->first();
        }

        $pending = (clone $query)->whereNull('approved_at')->whereIn('status', [
            HealthFormSubmission::STATUS_SUBMITTED, HealthFormSubmission::STATUS_NEEDS_CORRECTION, 'under_review',
        ])->latest('submitted_at')->latest('id')->first();

        return $pending ?: $query->whereIn('status', [HealthFormSubmission::STATUS_APPROVED, 'Approved'])
            ->whereNotNull('approved_at')->latest('submitted_at')->latest('id')->first();
    }

    public function updateExisting(
        HealthProfile|EmployeeHealthProfile $profile,
        array $updatedFields,
        ?HealthProfileCorrectionRequest $request = null,
        ?bool $preferApproved = null
    ): ?HealthFormSubmission {
        $submission = $this->target($profile, $request, $preferApproved);
        if ($submission) {
            $submission = HealthFormSubmission::query()->whereKey($submission->id)->lockForUpdate()->firstOrFail();
        }
        // Legacy records without a saved snapshot keep their files on the profile.
        // Never manufacture a new form or a partial medical snapshot for a file upload.
        if (!$submission || $submission->snapshotProfile() === []) {
            return $submission;
        }

        $allowedFields = $profile instanceof EmployeeHealthProfile
            ? ['student_photo', 'health_declaration', 'medical_certificate', 'chest_xray_document', 'pwd_id_proof']
            : HealthProfileSnapshotService::DOCUMENT_FIELDS;
        $snapshot = $submission->profile_snapshot;
        foreach (array_intersect($updatedFields, $allowedFields) as $field) {
            if (isset($snapshot['profile']) && is_array($snapshot['profile'])) {
                $snapshot['profile'][$field] = $profile->{$field};
            } else {
                $snapshot[$field] = $profile->{$field};
            }
        }
        $submission->forceFill(['profile_snapshot' => $snapshot])->save();

        return $submission;
    }
}
