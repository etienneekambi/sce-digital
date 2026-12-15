<?php
declare(strict_types=1);
namespace App\Tests\Security;

use PHPUnit\Framework\Assert;

final class RecipeDatabaseGuard
{
    public static function expectedDatabase(): string
    {
        $url = getenv('DATABASE_URL');
        Assert::assertIsString($url);
        $path = parse_url($url, PHP_URL_PATH);
        Assert::assertIsString($path);
        Assert::assertContains($path, [
            '/sce_digital_recette_c4',
            '/sce_digital_recette_c5',
            '/sce_digital_recette_c7',
        ], 'Only explicitly approved recipe databases are allowed.');

        return substr($path, 1).'_test';
    }
}
