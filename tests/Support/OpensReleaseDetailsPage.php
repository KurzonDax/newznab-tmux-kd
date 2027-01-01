<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Opens a release details page as the test's one browsing user, held in the using class's own
 * `private ?User $user`. `details()` calls InteractsWithReleaseBrowser::guid().
 */
trait OpensReleaseDetailsPage
{
    protected function user(): User
    {
        return $this->user ??= $this->browserUser();
    }

    protected function details(int $id): TestResponse
    {
        return $this->page('/details/'.$this->guid($id));
    }

    protected function page(string $uri): TestResponse
    {
        $this->resetGlobalComposerState();

        return $this->actingAs($this->user())->get($uri);
    }
}
