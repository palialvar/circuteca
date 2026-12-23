<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;

class GeneratePushKeys extends Command
{
    protected $signature = 'push:generate-keys';
    protected $description = 'Genera una configuración privada de Web Push sin mostrar las claves en pantalla';

    public function handle(): int
    {
        $path = storage_path('app/private/webpush.env');
        if (File::exists($path)) {
            $this->error('Ya existe storage/app/private/webpush.env. Conservá las claves actuales.');
            return self::FAILURE;
        }
        $opensslConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (PHP_OS_FAMILY === 'Windows' && ! getenv('OPENSSL_CONF') && is_file($opensslConfig)) {
            putenv('OPENSSL_CONF='.$opensslConfig);
        }
        $keys = VAPID::createVapidKeys();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "WEBPUSH_ENABLED=true\nWEBPUSH_PUBLIC_KEY={$keys['publicKey']}\nWEBPUSH_PRIVATE_KEY={$keys['privateKey']}\nWEBPUSH_SUBJECT=mailto:circuteca@gmail.com\n");
        @chmod($path, 0600);
        $this->info('Configuración guardada en storage/app/private/webpush.env. No publiques este archivo.');
        return self::SUCCESS;
    }
}
