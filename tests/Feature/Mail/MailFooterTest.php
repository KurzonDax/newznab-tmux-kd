<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Mail\ForgottenPassword;
use Tests\TestCase;

/**
 * The markdown mail footer takes its colour and size from the theme's `.footer p` and `.footer a`
 * rules after inlining (#1326); its own inline style keeps only the paragraph margins, which the
 * theme's `p { margin-top: 0 }` would otherwise take away.
 */
final class MailFooterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.name' => 'NNTmux', 'app.url' => 'http://localhost', 'mail.from.address' => 'noreply@example.test']);
    }

    public function test_the_footer_paragraphs_keep_their_margins_and_the_theme_colours_after_inlining(): void
    {
        $html = (new ForgottenPassword('https://example.test/reset/abc123'))->render();

        $this->assertMatchesRegularExpression('/<p style="([^"]*)">\s*This is an automated message/', $html);
        preg_match('/<p style="([^"]*)">\s*This is an automated message/', $html, $notice);
        $this->assertFooterParagraph($notice[1], 'margin: 6px 0 0;');

        $this->assertMatchesRegularExpression('/<p style="([^"]*)">\s*<a href="http:\/\/localhost\/contact-us" style="([^"]*)">Contact us<\/a>/', $html);
        preg_match('/<p style="([^"]*)">\s*<a href="http:\/\/localhost\/contact-us" style="([^"]*)">Contact us<\/a>/', $html, $contact);
        $this->assertFooterParagraph($contact[1], 'margin: 4px 0 0;');
        $this->assertStringContainsString('color: #64748b;', $contact[2]);
        $this->assertStringContainsString('text-decoration: underline;', $contact[2]);
        $this->assertStringNotContainsString('#2563eb', $contact[2]);
    }

    private function assertFooterParagraph(string $style, string $margin): void
    {
        $this->assertStringContainsString('font-size: 12px;', $style);
        $this->assertStringContainsString('color: #94a3b8;', $style);
        $this->assertStringNotContainsString('font-size: 16px;', $style);
        $this->assertStringNotContainsString('#334155', $style);
        $this->assertStringEndsWith($margin, $style, 'the margin comes after the theme\'s margin-top, so it wins');
    }
}
