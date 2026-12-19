<?php

namespace App\Http\Middleware;

use App;
use Auth;
use Closure;
use Config;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class XSS
{
    use \RachidLaasri\LaravelInstaller\Helpers\MigrationsHelper;

    /**
     * Rich-text fields that legitimately carry HTML, keyed by route name. These are the
     * CKEditor/TinyMCE editors (blog posts, CMS pages, e-mail notification templates); their
     * output is the only HTML that views print unescaped ({!! !!}).
     */
    protected array $richTextFields = [
        'blog.store' => ['content'],
        'blog.update' => ['content'],
        'pages.store' => ['content'],
        'pages.update' => ['content'],
        'notification.store' => ['message'],
        'notification.update' => ['message'],
    ];

    /**
     * Never altered: passwords and credentials must reach the controller byte-for-byte.
     */
    protected string $secretFieldPattern = '/(password|secret|token|_key$|^key$|api_key|signature)/i';

    public function handle($request, Closure $next)
    {
        if (Auth::check()) {
            $user = Auth::user();
            App::setLocale($user->lang);

            $timezone = getSettingsValByName('timezone');
            Config::set('app.timezone', $timezone);
            if (!empty($timezone)) {
                date_default_timezone_set($timezone);
            }

            if ($user->type == 'super admin' && $this->hasPendingMigrations()) {
                return redirect()->route('LaravelUpdater::welcome');
            }
        }

        $this->stripTagsFromInput($request);

        return $next($request);
    }

    /**
     * Defence in depth on top of Blade's {{ }} escaping: remove HTML tags from every
     * plain-text input field, except the rich-text CMS fields above and secrets.
     * Uploaded files are not part of input() and are left untouched.
     */
    protected function stripTagsFromInput(Request $request): void
    {
        $input = $request->input();
        if (empty($input) || !is_array($input)) {
            return;
        }

        $routeName = optional($request->route())->getName();
        $allowHtml = $this->richTextFields[$routeName] ?? [];

        $changed = false;
        foreach ($input as $key => $value) {
            if (in_array($key, $allowHtml, true) || preg_match($this->secretFieldPattern, (string) $key)) {
                continue;
            }
            $clean = $this->clean($value);
            if ($clean !== $value) {
                $input[$key] = $clean;
                $changed = true;
            }
        }

        if ($changed) {
            $request->merge($input);
        }
    }

    protected function clean($value)
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                if (is_string($k) && preg_match($this->secretFieldPattern, $k)) {
                    continue;
                }
                $value[$k] = $this->clean($v);
            }
            return $value;
        }

        if (is_string($value) && strpos($value, '<') !== false) {
            return strip_tags($value);
        }

        return $value;
    }

    /**
     * The installer's "pending migrations" check used to run (twice) on every super-admin
     * request. Cache a negative answer, keyed by the number of migration files, so a deploy that
     * adds migrations is still picked up immediately.
     */
    protected function hasPendingMigrations(): bool
    {
        $files = $this->getMigrations();
        $key = 'xss.pending_migrations.' . count($files);

        // Only the "nothing pending" answer is cached: while migrations are pending we re-check
        // every request so the redirect stops as soon as the updater has run them.
        if (Cache::get($key) === false) {
            return false;
        }

        try {
            $pending = count($files) - count($this->getExecutedMigrations()) > 0;
        } catch (\Throwable $e) {
            return false;
        }

        if (!$pending) {
            Cache::put($key, false, now()->addMinutes(10));
        }

        return $pending;
    }
}
