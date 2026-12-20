<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('no usa columnas TIMESTAMP en ninguna tabla (fechas en DATETIME(6) UTC)', function (): void {
    $columns = DB::select(
        "SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE = 'timestamp'"
    );

    expect($columns)->toBeEmpty('Usa dateTime(..., 6) o timestampsUtc() en lugar de timestamp().');
});

it('usa ULID como llave primaria en usuarios', function (): void {
    expect(Schema::getColumnType('users', 'id'))->toBe('char');
    $length = DB::scalar(
        "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id'"
    );
    expect((int) $length)->toBe(26);
});
