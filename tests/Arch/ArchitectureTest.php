<?php

arch('no se usan funciones de depuración en el código de la aplicación')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('la configuración global se lee con config(), nunca con env() (que solo funciona con la configuración sin cachear)')
    ->expect('env')
    ->not->toBeUsed();

arch('Core no depende de los módulos de negocio')
    ->expect('App\Core')
    ->not->toUse('App\Modules');

arch('los controladores de módulo terminan en Controller')
    ->expect('App\Modules')
    ->classes()
    ->toHaveSuffix('Controller')
    ->ignoring('App\Modules\*\Http\routes');
