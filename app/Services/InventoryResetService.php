<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\InventoryImportDraft;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class InventoryResetService
{
    private const RECORDS = [
        'consultations' => ['medicine', 'medicine_quantity', 'medicine_unit'],
        'consultation_medicines' => ['medicine', 'quantity', 'unit'],
        'consultation_supplies' => ['supply', 'quantity', 'unit'],
    ];

    public function preview(User $actor): array
    {
        abort_unless($actor->canAccessPermission('inventory.manage'), 403);
        $items = DB::table('items')->orderBy('id')->get();
        $result = ['item_count' => $items->count(), 'can_clear' => false, 'confirmation_token' => null];
        if ($items->isEmpty()) {
            return $result + ['message' => 'There are no inventory items to clear.'];
        }
        try {
            $this->assertSchema();
            $plan = $this->preservationPlan($items, false);
        } catch (ValidationException $exception) {
            return $result + ['message' => collect($exception->errors())->flatten()->first()];
        }
        return array_replace($result, [
            'can_clear' => true,
            'message' => 'Safety checks passed. Patient consultation and issuance records will be retained.',
            'patient_record_count' => count($plan['consultation_ids']),
            'medicine_line_count' => count($plan['patches']['consultation_medicines']),
            'supply_line_count' => count($plan['patches']['consultation_supplies']),
            'confirmation_token' => Crypt::encryptString(json_encode([
                'user_id' => (int) $actor->id, 'fingerprint' => $this->fingerprint($items),
                'expires_at' => now()->addMinutes(15)->timestamp,
            ], JSON_THROW_ON_ERROR)),
        ]);
    }

    public function clear(User $actor, string $token, string $confirmation): array
    {
        abort_unless($actor->canAccessPermission('inventory.manage'), 403);
        if ($confirmation !== 'DELETE INVENTORY') $this->block('Type DELETE INVENTORY exactly to confirm.');
        try {
            $approval = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            $this->block('The confirmation is invalid. Open Clear Current Inventory again.');
        }
        if ((int) ($approval['user_id'] ?? 0) !== (int) $actor->id || (int) ($approval['expires_at'] ?? 0) <= now()->timestamp) {
            $this->block('The confirmation expired or belongs to another admin. Open Clear Current Inventory again.');
        }
        $this->assertSchema();

        return DB::transaction(function () use ($actor, $approval) {
            // Match import's lock order (draft before item) to avoid stale draft targets.
            $drafts = InventoryImportDraft::orderBy('id')->lockForUpdate()->get();
            $items = DB::table('items')->orderBy('id')->lockForUpdate()->get();
            if ($items->isEmpty() || !hash_equals((string) ($approval['fingerprint'] ?? ''), $this->fingerprint($items))) {
                $this->block('Inventory changed after the preview. Nothing was deleted. Open Clear Current Inventory again.');
            }
            $plan = $this->preservationPlan($items, true);
            $counts = $this->recordCounts();
            $preserved = $this->patientFingerprint($plan['consultation_ids'], $plan['patches']);
            foreach ($plan['patches'] as $table => $patches) {
                foreach ($patches as $id => $values) {
                    // Do not change clinical quantities, recipients, dates, or timestamps.
                    DB::table($table)->where('id', $id)->update($values);
                }
            }
            $ids = $items->pluck('id')->all();
            $idSet = array_fill_keys($ids, true);
            $draftsRefreshed = 0;
            foreach ($drafts as $draft) {
                $payload = $draft->payload;
                $changed = false;
                foreach ($payload['rows'] ?? [] as $index => $row) {
                    if (!isset($idSet[$row['matched_item_id'] ?? 0])) continue;
                    $payload['rows'][$index]['matched_item_id'] = null;
                    $payload['rows'][$index]['matched_item_name'] = null;
                    $payload['rows'][$index]['match_status'] = trim((string) ($row['name'] ?? '')) !== '' ? 'New item' : 'Needs review';
                    $changed = true;
                }
                if ($changed) {
                    $draft->update(['payload' => $payload, 'version' => $draft->version + 1]);
                    $draftsRefreshed++;
                }
            }
            if (Schema::hasTable('inventory_logs') && Schema::hasColumn('inventory_logs', 'item_id')) {
                DB::table('inventory_logs')->whereIn('item_id', $ids)->delete();
            }
            DB::table('inventory_movements')->whereIn('item_id', $ids)->delete();
            DB::table('items')->whereIn('id', $ids)->delete();

            if ($counts !== $this->recordCounts() || !hash_equals($preserved, $this->patientFingerprint($plan['consultation_ids']))) {
                $this->block('Patient record verification failed. The entire reset was rolled back; nothing was deleted.');
            }
            if (DB::table('items')->exists()) {
                $this->block('Inventory changed during the reset. The entire reset was rolled back. Try again.');
            }
            ActivityLog::create([
                'user_id' => $actor->id, 'user_name' => $actor->name,
                'action' => 'Inventory Cleared',
                'description' => 'Permanently cleared '.$items->count().' inventory items and their stock movements. Preserved '.count($plan['consultation_ids']).' patient consultation records; refreshed '.$draftsRefreshed.' import drafts.',
                'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            ]);
            return ['deleted_items' => $items->count(), 'preserved_patient_records' => count($plan['consultation_ids']), 'refreshed_drafts' => $draftsRefreshed];
        }, 3);
    }

    private function assertSchema(): void
    {
        $tables = ['items', 'inventory_movements', 'inventory_import_drafts', 'activity_logs', ...array_keys(self::RECORDS)];
        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) $this->block('Inventory reset protection is not ready. Required database tables are missing.');
        }
        foreach (self::RECORDS as $table => [$name, $quantity, $unit]) {
            $columns = collect(Schema::getColumns($table))->keyBy('name');
            foreach (['id', 'item_id', $name, $quantity, $unit] as $column) {
                if (!$columns->has($column)) {
                    $this->block('Issuance protection is not ready. Apply the issued-medicine-units migration before clearing inventory.');
                }
            }
            if (!$columns['item_id']['nullable']) $this->block('Patient inventory links must support safe detachment before inventory can be cleared.');
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            if (Schema::hasTable('inventory_logs')) $tables[] = 'inventory_logs';
            $engines = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->whereIn('TABLE_NAME', $tables)->pluck('ENGINE');
            if ($engines->count() !== count($tables) || $engines->contains(fn ($engine) => strtoupper((string) $engine) !== 'INNODB')) {
                $this->block('All affected tables must support transactional rollback (InnoDB). Nothing can be cleared until this is verified.');
            }
        }
    }

    private function preservationPlan(Collection $items, bool $lock): array
    {
        $byId = $items->keyBy('id');
        // Stock-only issuance history is part of the explicitly confirmed reset.
        // Patient/consultation issuance records below are preserved independently.
        $patches = [];
        $consultationIds = [];
        foreach (self::RECORDS as $table => [$nameColumn, $quantityColumn, $unitColumn]) {
            $query = DB::table($table)->whereIn('item_id', $byId->keys())->orderBy('id');
            if ($lock) $query->lockForUpdate();
            $patches[$table] = [];
            foreach ($query->get() as $record) {
                $item = $byId[$record->item_id];
                $name = (string) $record->{$nameColumn};
                if (in_array(strtolower(trim($name)), ['', 'none', 'n/a', '-'], true)) $name = trim((string) $item->name);
                $unit = (string) $record->{$unitColumn};
                if (trim($unit) === '') {
                    $unit = $table === 'consultation_supplies'
                        ? trim((string) $item->unit)
                        : trim((string) ($item->dispensing_unit ?: $item->unit));
                }
                if (trim($name) === '' || trim($unit) === '' || mb_strlen($unit) > 50 || !is_numeric($record->{$quantityColumn}) || (float) $record->{$quantityColumn} <= 0) {
                    $this->block('A linked patient issuance has missing or invalid name, quantity, or unit. Correct the issuance details before clearing inventory. Nothing was deleted.');
                }
                $patches[$table][$record->id] = ['item_id' => null, $nameColumn => $name, $unitColumn => $unit];
                $consultationIds[] = (int) ($table === 'consultations' ? $record->id : $record->consultation_id);
            }
        }
        $consultationIds = array_values(array_unique($consultationIds));
        $query = DB::table('consultations')->whereIn('id', $consultationIds)->orderBy('id');
        if ($lock) $query->lockForUpdate();
        $parents = $query->get();
        if ($parents->count() !== count($consultationIds) || $parents->contains(fn ($row) =>
            trim((string) $row->consultation_date) === '' || strtotime((string) $row->consultation_date) === false
            || (empty($row->user_id) && trim((string) ($row->name ?? '')) === '')
        )) {
            $this->block('A linked issuance is missing its patient consultation or date. Correct the record before clearing inventory. Nothing was deleted.');
        }
        return compact('patches') + ['consultation_ids' => $consultationIds];
    }

    private function recordCounts(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), array_keys(self::RECORDS));
    }

    private function patientFingerprint(array $consultationIds, array $expectedPatches = []): string
    {
        $records = [];
        foreach (array_keys(self::RECORDS) as $table) {
            $records[$table] = DB::table($table)->whereIn($table === 'consultations' ? 'id' : 'consultation_id', $consultationIds)->orderBy('id')->get()->all();
            foreach ($records[$table] as $record) {
                foreach ($expectedPatches[$table][$record->id] ?? [] as $column => $value) $record->{$column} = $value;
            }
        }
        return hash('sha256', json_encode($records, JSON_THROW_ON_ERROR));
    }

    private function fingerprint(Collection $items): string
    {
        return hash('sha256', $items->toJson());
    }

    private function block(string $message): never
    {
        throw ValidationException::withMessages(['clear_inventory' => $message]);
    }
}
