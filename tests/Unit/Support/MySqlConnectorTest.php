<?php

namespace Tests\Unit\Support;

use App\Database\MySqlConnector;
use Illuminate\Support\Sleep;
use PDO;
use PDOException;
use Tests\TestCase;

class MySqlConnectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    public function testIsUsedByTheApplication()
    {
        $this->assertInstanceOf(MySqlConnector::class, $this->app->make('db.connector.mysql'));
    }

    public function testTriesAgainWhenTheServerIsBusy()
    {
        $connector = $this->connector('SQLSTATE[HY000] [2002] Operation not permitted', 2);

        $this->assertInstanceOf(PDO::class, $connector->createConnection('', [], []));
        $this->assertSame(3, $connector->attempts);

        Sleep::assertSleptTimes(2);
    }

    public function testGivesUpAfterAWhile()
    {
        $connector = $this->connector('SQLSTATE[HY000] [2002] Operation not permitted', 100);

        try {
            $connector->createConnection('', [], []);
            $this->fail();
        } catch (PDOException $e) {
            $this->assertSame(4, $connector->attempts);
        }
    }

    public function testDoesNotTryAgainWithAWrongPassword()
    {
        $connector = $this->connector('SQLSTATE[HY000] [1045] Access denied', 100);

        try {
            $connector->createConnection('', [], []);
            $this->fail();
        } catch (PDOException $e) {
            $this->assertSame(1, $connector->attempts);
        }
    }

    protected function connector($message, $failures)
    {
        return new class($message, $failures) extends MySqlConnector
        {
            public $attempts = 0;

            public function __construct(protected $message, protected $failures)
            {
            }

            protected function createPdoConnection($dsn, $username, $password, $options)
            {
                if ($this->attempts++ < $this->failures) {
                    throw new PDOException($this->message);
                }

                return new PDO('sqlite::memory:');
            }
        };
    }
}
