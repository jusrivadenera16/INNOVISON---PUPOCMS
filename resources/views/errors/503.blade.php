@if (app()->isDownForMaintenance())
    @include('maintenance', [
        'estimatedCompletion' => null,
        'lastUpdated' => null,
    ])
@else
    @include('errors.universal', ['errorCode' => 503])
@endif
