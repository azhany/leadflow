<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');
uses(PHPUnit\Framework\TestCase::class)->in('Unit');

/**
 * Repository-relative fixture path that works on any checkout/CI runner.
 */
function repo_path(string $path = ''): string
{
    $root = dirname(__DIR__, 3);

    return $path === '' ? $root : $root.'/'.ltrim($path, '/');
}
