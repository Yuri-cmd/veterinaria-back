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

it('los controladores de módulo terminan en Controller', function (): void {
    $archivos = glob(app_path('Modules/*/Http/Controllers/*.php')) ?: [];

    expect($archivos)->not->toBeEmpty();
    foreach ($archivos as $archivo) {
        expect(str_ends_with($archivo, 'Controller.php'))->toBeTrue("{$archivo} debe terminar en Controller.");
    }
});
