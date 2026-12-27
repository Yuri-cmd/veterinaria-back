<?php

use App\Core\Ai\AiServiceProvider;
use App\Core\Messaging\MessagingServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    AiServiceProvider::class,
    MessagingServiceProvider::class,
    HorizonServiceProvider::class,
];
