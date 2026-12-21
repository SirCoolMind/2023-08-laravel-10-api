<?php

namespace HafizRuslan\Feedbacks\Console;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Mints the Passport personal access token the Claude Code feedback skills
 * (/senarai-feedback, /betulkan-feedback) use. Running it again rotates the
 * token: earlier tokens with the same name are revoked.
 */
class FixerTokenCommand extends Command
{
    protected $signature = 'feedbacks:fixer-token
        {user=1 : User id that owns the feedback websites}
        {--name=claude-feedback-fixer : Token name; older tokens with this name are revoked}
        {--path= : Write the token to this file (chmod 600) instead of printing it}
        {--revoke : Only revoke the tokens with this name}';

    protected $description = 'Create or rotate the API token for the Claude Code feedback skills';

    public function handle(): int
    {
        $user = User::find($this->argument('user'));

        if (!$user) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $name = $this->option('name');
        $revoked = $user->tokens()->where('name', $name)->where('revoked', false)->update(['revoked' => true]);
        $this->info("Revoked {$revoked} earlier '{$name}' token(s) for user {$user->id}.");

        if ($this->option('revoke')) {
            return self::SUCCESS;
        }

        $token = $user->createToken($name)->accessToken;
        $path = $this->option('path');

        if (!$path) {
            $this->line($token);

            return self::SUCCESS;
        }

        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            $this->error("Cannot create {$dir}.");

            return self::FAILURE;
        }

        $old = umask(0077);
        file_put_contents($path, $token.PHP_EOL);
        umask($old);
        chmod($path, 0600);

        $this->info("Token written to {$path} (mode 600). It expires in 6 months; run this again to rotate it.");

        return self::SUCCESS;
    }
}
