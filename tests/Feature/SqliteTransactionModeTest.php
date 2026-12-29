<?php

it('uses immediate sqlite transactions so concurrent writes wait instead of failing', function () {
    // With WAL + DEFERRED, two concurrent read-then-write transactions (such
    // as rate-limiter cache increments) can fail immediately with
    // "database is locked" when upgrading to a write lock, bypassing
    // busy_timeout. IMMEDIATE acquires the write lock up front so SQLite's
    // busy handler serializes writers instead.
    expect(config('database.connections.sqlite.transaction_mode'))->toBe('IMMEDIATE');
});
