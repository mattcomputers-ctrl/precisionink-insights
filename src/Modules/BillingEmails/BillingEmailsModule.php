<?php

declare(strict_types=1);

namespace PII\Modules\BillingEmails;

use PII\Core\Module;
use PII\Core\Router;

/**
 * Customer Billing Email List (Matt, 2026-12-07) — every bill-to account
 * (Entity.IsBillTo = 1) with the email addresses on its entity record
 * (Entities.Email is a semicolon-separated list in CMS). Live CMS,
 * read-only; accounts with NO email on file are listed and flagged so
 * the gaps are visible too.
 */
class BillingEmailsModule extends Module
{
    public function key(): string         { return 'billing_emails'; }
    public function name(): string        { return 'Customer Billing Email List'; }
    public function basePath(): string    { return '/billing-emails'; }
    public function icon(): string        { return '✉'; }
    public function description(): string { return 'Every bill-to account and the email addresses on file for it.'; }
    public function viewsPath(): ?string  { return __DIR__ . '/Views'; }
    public function permissionKey(): string { return 'billing_emails.view'; }

    public function permissions(): array
    {
        return [
            'billing_emails.view' => 'See the customer billing email list (bill-to accounts + their emails)',
        ];
    }

    public function syncJobs(): array
    {
        return [];   // live CMS
    }

    public function registerRoutes(Router $router): void
    {
        $c = BillingEmailsController::class;
        $router->group('/billing-emails', function (Router $r) use ($c) {
            $r->get('',        $c . '@index');
            $r->get('/export', $c . '@export');
        });
    }
}
