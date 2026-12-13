<?php

namespace App\Services\Audit;

/**
 * BR21: where an audited action came from — web, api, import, integration, queue, assistant, console.
 * Set explicitly with AuditContext::run('import', fn () => ...) or detected from the request / command / queued job.
 */
class AuditContext
{
    public const SOURCES = [
        'web' => 'Web (user)', 'api' => 'API', 'import' => 'Import', 'integration' => 'Integration',
        'queue' => 'Background job', 'assistant' => 'Assistant', 'console' => 'Scheduled / console',
    ];

    /** Console commands that talk to outside systems (eTIMS, M-Pesa, mailboxes, banks, GavaConnect). */
    private const INTEGRATION_COMMANDS = '/(etims|mpesa|mailbox|gava|kra|bank|outbox|sync|webhook)/i';

    private static array $stack = [];

    private static ?string $command = null;

    public static function run(string $source, callable $callback): mixed
    {
        self::$stack[] = $source;
        try {
            return $callback();
        } finally {
            array_pop(self::$stack);
        }
    }

    public static function push(string $source): void { self::$stack[] = $source; }

    public static function pop(): void { array_pop(self::$stack); }

    public static function command(?string $name): void { self::$command = $name; }

    public static function current(): string
    {
        if (self::$stack) {
            return end(self::$stack);
        }
        if (! app()->runningInConsole()) {
            $r = request();
            if ($r->is('webhooks/*') || $r->is('*/callback*')) {
                return 'integration';
            }
            if ($r->is('api/*')) {
                return 'api';
            }
            $route = (string) $r->route()?->getName();
            $action = (string) $r->route()?->getActionMethod();
            if (str_contains($route, 'import') || str_contains(strtolower($action), 'import')) {
                return 'import';
            }
            if (str_contains($route, 'assistant')) {
                return 'assistant';
            }

            return 'web';
        }
        $cmd = self::$command ?? implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 3));

        return preg_match(self::INTEGRATION_COMMANDS, $cmd) ? 'integration' : 'console';
    }
}
