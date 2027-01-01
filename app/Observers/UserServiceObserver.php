<?php

declare(strict_types=1);

namespace App\Observers;

use App\Mail\NewAccountCreatedEmail;
use App\Mail\WelcomeEmail;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserServiceObserver
{
    /**
     * Handle the user "created" event.
     */
    public function created(User $user): void
    {
        $roleData = Role::query()->where('id', $user->roles_id);
        $rateLimit = $roleData->value('rate_limit');
        $roleName = $roleData->value('name');
        $user->syncRoles([$roleName]);
        $user->update(
            [
                'api_token' => md5(Str::random(40)),
                'rate_limit' => $rateLimit,
            ]
        );
        if (! empty(config('mail.from.address') && File::isFile(base_path().'/_install/install.lock'))) {
            Mail::to(config('mail.from.address'))->queue((new NewAccountCreatedEmail($user))->onQueue('newreg'));
            Mail::to($user->email)->queue((new WelcomeEmail($user))->onQueue('welcomeemails'));
            $user->sendEmailVerificationNotification();
        }
    }
}
