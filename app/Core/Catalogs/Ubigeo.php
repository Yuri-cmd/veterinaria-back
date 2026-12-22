<?php

namespace App\Core\Catalogs;

use Illuminate\Database\Eloquent\Model;

/**
 * Ubigeo INEI (departamento, provincia, distrito). Es un dato nacional, igual para todas las clínicas.
 *
 * @property string $code
 * @property string $name
 * @property string $level
 * @property string|null $parent_code
 */
class Ubigeo extends Model
{
    public const LEVELS = ['department', 'province', 'district'];

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'level', 'parent_code'];
}
