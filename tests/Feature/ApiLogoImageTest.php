<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Issue #1371: the v1 caps `server.image` and the API/RSS `<image url>` name
 * `/assets/images/tmux_logo.png`, so that file must ship in `public/`.
 * 220x60 is the size of the logo as it shipped before its deletion.
 */
final class ApiLogoImageTest extends TestCase
{
    public function test_the_logo_the_api_and_rss_publish_is_a_220_by_60_png_in_public(): void
    {
        $logo = public_path('assets/images/tmux_logo.png');

        $this->assertFileExists($logo);

        $size = getimagesize($logo);
        $this->assertIsArray($size);

        [$width, $height, $type] = $size;

        $this->assertSame(220, $width);
        $this->assertSame(60, $height);
        $this->assertSame(IMAGETYPE_PNG, $type);
    }
}
