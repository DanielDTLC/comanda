<?php

namespace Tests\Feature;

use Tests\TestCase;

class InstallableAppTest extends TestCase
{
    public function test_manifest_points_to_images_that_exist_with_their_declared_size(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));

        foreach ([...$manifest['icons'], ...$manifest['screenshots']] as $image) {
            $size = getimagesize(public_path($image['src']));
            $this->assertSame([$image['sizes'], $image['type']], ["{$size[0]}x{$size[1]}", $size['mime']], $image['src']);
        }
    }

    public function test_offline_copy_never_includes_private_data(): void
    {
        preg_match('#PUBLIC_API = /(.+)/;#', file_get_contents(public_path('sw.js')), $match);
        $saved = fn (string $path) => preg_match('#'.str_replace('\/', '/', $match[1]).'#', $path) === 1;

        $this->assertTrue($saved('/api/v1/branches'));
        $this->assertTrue($saved('/api/v1/branches/1/menu'));
        foreach (['orders', 'orders/1', 'invoices', 'cash-closes', 'addresses', 'users', 'branches/1/inventory'] as $private) {
            $this->assertFalse($saved("/api/v1/{$private}"), $private);
        }
    }
}
