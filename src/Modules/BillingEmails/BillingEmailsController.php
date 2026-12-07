<?php

declare(strict_types=1);

namespace PII\Modules\BillingEmails;

use PII\Core\CMSDatabase;
use PII\Core\CMSUnavailableException;
use PII\Core\Database;
use PII\Modules\OrderReadiness\ListExporter;

require_once dirname(__DIR__, 2) . '/Helpers/layout.php';

/**
 * BillingEmailsController — live, read-only CMS queries.
 *
 * Bill-to accounts = Entities WHERE IsBillTo = 1. The Email field holds
 * a semicolon- (sometimes comma-) separated list; it is split so every
 * address shows on its own line. Accounts without any email stay on the
 * list, flagged, so missing ones can be chased down.
 */
class BillingEmailsController
{
    public function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $showInactive = ($_GET['inactive'] ?? '') === '1';
        $rows = [];
        $error = null;

        try {
            $rows = $this->accounts($q, $showInactive);
        } catch (CMSUnavailableException $e) {
            $error = $e->friendlyMessage();
        } catch (\Throwable $e) {
            $error = 'CMS query failed: ' . $e->getMessage();
        }

        $emailCount = 0;
        $missing = 0;
        foreach ($rows as $r) {
            $emailCount += count($r['emails']);
            if ($r['emails'] === []) {
                $missing++;
            }
        }

        layout('billing_emails::index', [
            'pageTitle'    => 'Customer Billing Email List',
            'rows'         => $rows,
            'q'            => $q,
            'showInactive' => $showInactive,
            'emailCount'   => $emailCount,
            'missing'      => $missing,
            'error'        => $error,
        ], 'billing_emails');
    }

    /** Excel/CSV: one row per email address (ready for a mailing list). */
    public function export(): void
    {
        require_permission('export');
        try {
            $rows = $this->accounts(trim((string) ($_GET['q'] ?? '')), ($_GET['inactive'] ?? '') === '1');
        } catch (\Throwable $e) {
            $_SESSION['_flash']['error'] = $e instanceof CMSUnavailableException
                ? $e->friendlyMessage() : 'CMS query failed: ' . $e->getMessage();
            back();
        }

        $out = [];
        foreach ($rows as $r) {
            $status = $r['inactive'] ? 'inactive' : 'active';
            if ($r['emails'] === []) {
                $out[] = [$r['code'], $r['name'], $r['contact'], '', $r['phone'], $status];
                continue;
            }
            foreach ($r['emails'] as $email) {
                $out[] = [$r['code'], $r['name'], $r['contact'], $email, $r['phone'], $status];
            }
        }

        Database::getInstance()->insert('audit_log', [
            'user_id' => current_user_id(), 'entity_type' => 'billing_emails',
            'entity_id' => null, 'action' => 'export',
            'details' => json_encode(['rows' => count($out)]),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        ListExporter::stream('Customer billing emails',
            ['Account', 'Name', 'Contact', 'Email', 'Phone', 'Status'],
            $out, ($_GET['format'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx');
    }

    /** @return list<array{code:string,name:string,contact:string,phone:string,emails:list<string>,inactive:bool,terms:string}> */
    private function accounts(string $q, bool $showInactive): array
    {
        $cms = CMSDatabase::getInstance();

        $where = 'e.IsBillTo = 1';
        $params = [];
        if (!$showInactive) {
            $where .= ' AND COALESCE(e.Inactive, 0) = 0';
        }
        if ($q !== '') {
            $like = '%' . cms_like_escape($q) . '%';
            $where .= " AND (e.EntityCode LIKE ? ESCAPE '!' OR e.EntityName LIKE ? ESCAPE '!'
                OR e.Contact LIKE ? ESCAPE '!' OR e.Email LIKE ? ESCAPE '!')";
            $params = array_fill(0, 4, $like);
        }

        $rows = [];
        foreach ($cms->fetchAll("
            SELECT e.EntityCode, e.EntityName, e.Contact, e.Phone, e.Email, e.Inactive, e.Terms
            FROM CMS.dbo.Entities e
            WHERE {$where}
            ORDER BY e.EntityName, e.EntityCode", $params) as $r) {
            $emails = array_values(array_filter(array_map('trim',
                preg_split('/[;,]+/', (string) ($r['Email'] ?? '')) ?: []),
                fn($e) => $e !== ''));
            $rows[] = [
                'code'     => (string) $r['EntityCode'],
                'name'     => (string) ($r['EntityName'] ?? ''),
                'contact'  => (string) ($r['Contact'] ?? ''),
                'phone'    => (string) ($r['Phone'] ?? ''),
                'emails'   => $emails,
                'inactive' => (int) ($r['Inactive'] ?? 0) === 1,
                'terms'    => (string) ($r['Terms'] ?? ''),
            ];
        }
        return $rows;
    }
}
