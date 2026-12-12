<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Modules\Platform\Support\EnvFile;

it('writes values that are read back exactly', function () {
    $path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($path, "APP_NAME=\"Devinar CRM\"\nDB_CONNECTION=sqlite\n# DB_HOST=keep-this-comment\n");

    $values = [
        'DB_CONNECTION' => 'mariadb',
        'DB_HOST' => 'localhost',
        'DB_PASSWORD' => 'p@ss #1 $x ${HOME}',
        'DB_USERNAME' => "it's \"quoted\" \\ here",
        'APP_URL' => 'https://crm.example.com',
        'EMPTY' => '',
    ];

    EnvFile::set($path, $values);
    EnvFile::set($path, ['DB_HOST' => '127.0.0.1']);

    $contents = (string) file_get_contents($path);
    $parsed = Dotenv::parse($contents);

    expect($parsed['DB_CONNECTION'])->toBe('mariadb')
        ->and($parsed['DB_HOST'])->toBe('127.0.0.1')
        ->and($parsed['DB_PASSWORD'])->toBe($values['DB_PASSWORD'])
        ->and($parsed['DB_USERNAME'])->toBe($values['DB_USERNAME'])
        ->and($parsed['APP_URL'])->toBe('https://crm.example.com')
        ->and($parsed['APP_NAME'])->toBe('Devinar CRM')
        ->and($contents)->toContain('# DB_HOST=keep-this-comment')
        ->and(substr_count($contents, 'DB_HOST='))->toBe(2);

    unlink($path);
});
