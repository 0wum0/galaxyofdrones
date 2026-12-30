<?php

namespace App\Exceptions;

use App\Database\MySqlConnector;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Support\Facades\DB;
use PDO;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * Tells the page that it can send the same request again.
     */
    const REPEAT_HEADER = 'X-Repeat';

    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {});

        // The database has no room for a moment, so the page can ask again.
        $this->map(QueryException::class, function (QueryException $e) {
            if (! MySqlConnector::isTemporary($e)) {
                return $e;
            }

            return new ServiceUnavailableHttpException(1, $e->getMessage(), $e, 0, $this->isUntouched()
                ? [static::REPEAT_HEADER => '1']
                : []);
        });
    }

    /**
     * Did the request fail before it could change anything?
     *
     * @return bool
     */
    protected function isUntouched()
    {
        return collect(DB::getConnections())->every(
            fn ($connection) => ! $connection->getRawPdo() instanceof PDO
        );
    }
}
