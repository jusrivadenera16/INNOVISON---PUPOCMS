@include('errors.universal', [
    'errorCode' => method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500,
])
