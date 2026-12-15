<?php

use Illuminate\Support\Facades\DB;

it('uses PostgreSQL and the pos_testing database for tests', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('pos_testing');
});

it('configures Asia/Karachi as the default application timezone', function () {
    expect(config('app.timezone'))->toBe('Asia/Karachi')
        ->and(date_default_timezone_get())->toBe('Asia/Karachi');
});
