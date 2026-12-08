<?php

namespace App\Console\Commands;

use App\Services\Auth\TeacherBetaInvitationService;
use App\Support\TeacherBeta;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class InviteTeacherBetaCommand extends Command
{
    protected $signature = 'mutqin:invite-teacher
        {email : Teacher email address}
        {--name= : Name shown on the account}
        {--revoke : Revoke an active invitation}';

    protected $description = 'Issue a unique teacher login for the beta.mutqin.ai environment.';

    public function handle(TeacherBetaInvitationService $invitations): int
    {
        if (! TeacherBeta::provisioningEnabled()) {
            $this->error('This command only runs when MUTQIN_TEACHER_BETA_ENABLED=true and APP_URL is https://beta.mutqin.ai.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('email');

        try {
            if ($this->option('revoke')) {
                $invitations->revoke($email);
                $this->info('Invitation revoked for '.$email.'.');

                return self::SUCCESS;
            }

            $result = $invitations->invite($email, $this->option('name') ? (string) $this->option('name') : null);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($result['rotated']
            ? 'Rotated credentials for '.$result['user']->email.'.'
            : 'Invited '.$result['user']->email.' as a teacher.');
        $this->line('Email: '.$result['user']->email);
        $this->line('Password: '.$result['password']);
        if (! empty($result['invite_url'])) {
            $this->line('Register URL: '.$result['invite_url']);
        }
        $this->comment('Password shown once. Prefer sharing the register URL so teachers create their own account.');

        return self::SUCCESS;
    }
}
