<?php

namespace HafizRuslan\Feedbacks\Support;

/** Cleans what the owner types for a project's GitHub repository and its folder on their computer. */
class ProjectLocation
{
    /** GitHub owner/name. */
    public const REPOSITORY_RULE = 'regex:/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})\/(?!\.{1,2}\z)[A-Za-z0-9._-]{1,100}\z/';

    /** A full path: /home/me/app, ~/app, C:\app or \\wsl.localhost\Ubuntu\app. No ".." and no control characters. */
    public const PATH_RULE = 'regex:/\A(?!.*(?:^|[\/\\\\])\.\.(?:[\/\\\\]|\z))(?:~?\/|[A-Za-z]:[\/\\\\]|\\\\\\\\)[^\x00-\x1F]+\z/u';

    /** Turns any GitHub address (https, ssh, a page inside the repo) into owner/name. Drops credentials in the URL. */
    public static function repository(?string $value): ?string
    {
        $value = trim((string) $value);

        if (preg_match('/^(?:(?:https?|ssh|git):\/\/)?(?:[^@\/\s]+@)?(?:www\.)?github\.com[:\/]+([^\/\s]+)\/([^\/\s?#]+)/i', $value, $m)) {
            $value = $m[1].'/'.$m[2];
        }

        return preg_replace('/\.git$/i', '', rtrim($value, '/')) ?: null;
    }

    /** Drops the quotes that Windows "Copy as path" adds, and any trailing slash. */
    public static function path(?string $value): ?string
    {
        return rtrim(trim((string) $value, " \t\"'"), '/\\') ?: null;
    }

    /** The last folder of a path. */
    public static function folder(string $path): string
    {
        return preg_split('/[\/\\\\]/', $path)[substr_count(strtr($path, '\\', '/'), '/')];
    }
}
