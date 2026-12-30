<?php

namespace App\Database;

use Illuminate\Database\Connectors\MySqlConnector as BaseMySqlConnector;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

class MySqlConnector extends BaseMySqlConnector
{
    /**
     * The delays between the attempts in milliseconds.
     *
     * @var int[]
     */
    protected const DELAYS = [100, 300, 600];

    /**
     * {@inheritdoc}
     *
     * A shared server refuses a connection for a moment when many requests
     * arrive at once, so it is worth to try it again.
     */
    public function createConnection($dsn, array $config, array $options)
    {
        foreach (self::DELAYS as $delay) {
            try {
                return parent::createConnection($dsn, $config, $options);
            } catch (Throwable $e) {
                if (! static::isTemporary($e)) {
                    throw $e;
                }

                Sleep::for($delay)->milliseconds();
            }
        }

        return parent::createConnection($dsn, $config, $options);
    }

    /**
     * Is the server only refusing the connection for a moment?
     *
     * @return bool
     */
    public static function isTemporary(Throwable $e)
    {
        return Str::contains($e->getMessage(), [
            '[2002] Operation not permitted',
            '[2002] Resource temporarily unavailable',
            '[1040]',
            '[1203]',
        ]);
    }
}
