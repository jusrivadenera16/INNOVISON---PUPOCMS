<?php

namespace App\Http\Middleware;

use App\Support\ReportExportProgress;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, StreamedResponse};

class TrackReportExportProgress
{
    public function handle(Request $request, Closure $next)
    {
        // Runs after the existing authentication, export permission and role middleware.
        $actor = auth('admin')->user() ?? $request->user();
        abort_unless($actor, 401);
        if ($request->query->has('export_progress_status')) {
            $id = $request->query('export_progress_status');
            abort_unless(is_string($id) && Str::isUuid($id), 422);
            $request->attributes->set(ReportExportProgress::STATUS_ATTRIBUTE, true);
            return response()->json(ReportExportProgress::read(ReportExportProgress::key($actor->id, $request->path(), $id)))
                ->header('Cache-Control', 'no-store, private');
        }

        $previous = $request->attributes->get(ReportExportProgress::ATTRIBUTE);
        $id = $request->header('X-Export-Progress-ID');
        if ($id !== null) {
            abort_unless(Str::isUuid($id), 422);
            $request->attributes->set(ReportExportProgress::ATTRIBUTE, ['key' => ReportExportProgress::key($actor->id, $request->path(), $id), 'percent' => 0]);
            ReportExportProgress::report(2, 'Preparing document');
        }
        try {
            $response = $next($request);
            if ($response->isSuccessful()) {
                ReportExportProgress::report(85, 'Receiving file');
                $mime = strtolower($response->headers->get('Content-Type', ''));
                if (str_contains($mime, 'application/pdf') || str_contains($mime, 'spreadsheetml.sheet') || str_contains($mime, 'text/csv')) {
                    $response->headers->set('Cache-Control', 'no-store, private');
                    $response->headers->set('X-Content-Type-Options', 'nosniff');
                    if (!$response instanceof StreamedResponse && !$response instanceof BinaryFileResponse) {
                        $response->headers->set('Content-Length', (string) strlen($response->getContent()));
                    }
                }
            }
            return $response;
        } finally {
            if ($previous === null) $request->attributes->remove(ReportExportProgress::ATTRIBUTE);
            else $request->attributes->set(ReportExportProgress::ATTRIBUTE, $previous);
        }
    }
}
