<?php

namespace Tests\Unit\Support;

use App\Exceptions\Handler;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\TestCase;

class HandlerTest extends TestCase
{
    public function testDatabaseWithoutRoomCanBeAskedAgain()
    {
        DB::purge();

        $this->fails('SQLSTATE[HY000] [2002] Operation not permitted');

        $this->putJson('/fails')->assertStatus(503)->assertHeader(Handler::REPEAT_HEADER);
    }

    public function testARequestThatUsedTheDatabaseIsNotRepeated()
    {
        DB::connection()->getPdo();

        $this->fails('SQLSTATE[HY000] [2002] Operation not permitted');

        $this->putJson('/fails')->assertStatus(503)->assertHeaderMissing(Handler::REPEAT_HEADER);
    }

    public function testOtherErrorsStayErrors()
    {
        $this->fails('SQLSTATE[42S02] Base table not found');

        $this->putJson('/fails')->assertStatus(500)->assertHeaderMissing(Handler::REPEAT_HEADER);
    }

    protected function fails($message)
    {
        Route::put('fails', function () use ($message) {
            throw new QueryException('mysql', 'select 1', [], new PDOException($message));
        });
    }
}
