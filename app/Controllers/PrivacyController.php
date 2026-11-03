<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Portal\PortalAuth;
use MediFlow\Privacy\Consents;
use MediFlow\Privacy\CookieConsent;
use MediFlow\Privacy\LegalPages;
use MediFlow\Privacy\PatientExport;
use MediFlow\Privacy\Retention;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\SettingsService;

/** Data-protection tooling: legal pages, cookie consent, consents, ROPA, breaches, retention and exports. */
final class PrivacyController extends Controller
{
    // ---------- hub & settings ----------

    public function hub(Request $request): void
    {
        $db = Database::instance();
        $this->view('privacy/hub', [
            'pageTitle' => 'Data protection',
            'legal' => LegalPages::all(),
            'openRequests' => (int) $db->value("SELECT COUNT(*) FROM data_requests WHERE status IN ('open','in_progress')"),
            'overdueRequests' => (int) $db->value("SELECT COUNT(*) FROM data_requests WHERE status IN ('open','in_progress') AND due_date < ?", [local_now()->format('Y-m-d')]),
            'openBreaches' => (int) $db->value("SELECT COUNT(*) FROM breach_incidents WHERE status <> 'closed'"),
            'draftActivities' => (int) $db->value("SELECT COUNT(*) FROM processing_activities WHERE status = 'draft'"),
        ]);
    }

    public function saveSettings(Request $request): void
    {
        $d = $this->validate($request->only(['dpo_name', 'dpo_email', 'request_days', 'breach_hours', 'audit_years', 'notifications_days', 'operational_days', 'patient_review_years']), [
            'dpo_name' => 'max:120', 'dpo_email' => 'email|max:190', 'request_days' => 'required|integer', 'breach_hours' => 'required|integer',
            'audit_years' => 'required|integer', 'notifications_days' => 'required|integer', 'operational_days' => 'required|integer', 'patient_review_years' => 'required|integer',
        ], ['dpo_name' => 'DPO name', 'dpo_email' => 'DPO email']);
        $clamp = static fn ($v, $min, $max) => (string) max($min, min($max, (int) $v));
        $changed = SettingsService::setMany([
            'privacy.dpo_name' => $d['dpo_name'] ?: null, 'privacy.dpo_email' => $d['dpo_email'] ?: null,
            'privacy.request_days' => $clamp($d['request_days'], 1, 90), 'privacy.breach_notify_hours' => $clamp($d['breach_hours'], 1, 720),
            'retention.audit_years' => $clamp($d['audit_years'], 1, 50), 'retention.notifications_days' => $clamp($d['notifications_days'], 30, 3650),
            'retention.operational_days' => $clamp($d['operational_days'], 7, 3650), 'retention.patient_review_years' => $clamp($d['patient_review_years'], 1, 100),
        ], Auth::id());
        AuditLogger::log('settings.updated', null, 'settings', ['keys' => $changed]);
        Session::flash('success', 'Data protection settings saved.');
        Response::redirect('/privacy');
    }

    // ---------- legal pages ----------

    public function legalIndex(Request $request): void
    {
        $this->view('privacy/legal_index', ['pageTitle' => 'Legal pages', 'pages' => LegalPages::all()]);
    }

    public function legalEdit(Request $request, string $slug): void
    {
        $page = LegalPages::get($slug) ?? Response::abort(404);
        $this->view('privacy/legal_edit', ['pageTitle' => 'Edit: ' . $page['title'], 'p' => $page, 'preview' => LegalPages::render(LegalPages::fill($page['body']))]);
    }

    public function legalSave(Request $request, string $slug): void
    {
        $page = LegalPages::get($slug) ?? Response::abort(404);
        $title = mb_substr(trim((string) $request->input('title', '')), 0, 150) ?: $page['title'];
        $body = str_replace("\r\n", "\n", (string) $request->input('body', ''));
        if (!mb_check_encoding($body, 'UTF-8') || !mb_check_encoding($title, 'UTF-8')) {
            $this->failBack(['body' => 'The text contains characters that are not valid UTF-8. Paste it as plain text and try again.'], ['title' => '']);
        }
        if (mb_strlen(trim($body)) < 20) {
            $this->failBack(['body' => 'The page is empty.'], ['title' => $title]);
        }
        $publish = $request->input('publish') === '1';
        if ($publish && str_contains($body, 'DRAFT TEMPLATE')) {
            $this->failBack(['body' => 'Remove the "DRAFT TEMPLATE" notice (after completing the bracketed items) before publishing.'], ['title' => $title, 'body' => $body]);
        }
        LegalPages::save($slug, $title, $body, $publish);
        Session::flash('success', $publish ? 'Published.' : 'Saved as draft (not visible to the public).');
        Response::redirect('/privacy/legal/' . $slug);
    }

    /** Public page. Drafts are visible only to staff who manage them (as a preview). */
    public function legalShow(Request $request, string $slug): void
    {
        $page = LegalPages::get($slug) ?? Response::abort(404);
        $preview = !$page['is_published'] && can('privacy.manage');
        if (!$page['is_published'] && !$preview) {
            Response::abort(404, 'This page has not been published by the hospital yet.');
        }
        $this->view('privacy/legal_show', ['pageTitle' => $page['title'], 'p' => $page, 'html' => LegalPages::render(LegalPages::fill($page['body'])), 'preview' => $preview], 'layouts/public');
    }

    // ---------- cookie consent ----------

    public function cookieSettings(Request $request): void
    {
        $this->view('privacy/cookie_settings', ['pageTitle' => 'Cookie settings', 'pref' => CookieConsent::preferences()], 'layouts/public');
    }

    /** Works without JavaScript. The strictly-necessary consent cookie records only the visitor's choice. */
    public function consent(Request $request): void
    {
        $prefs = match ((string) $request->input('choice', '')) {
            'all' => true,
            'reject' => false,
            default => $request->input('preferences') === '1',
        };
        CookieConsent::store($prefs);
        Session::flash('success', $prefs ? 'Your cookie choice was saved: preferences allowed.' : 'Your cookie choice was saved: essential cookies only.');
        Response::back('/');
    }

    // ---------- record of processing activities ----------

    public function processing(Request $request): void
    {
        $this->view('privacy/processing', ['pageTitle' => 'Record of processing activities', 'rows' => Database::instance()->all("SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS reviewer FROM processing_activities a LEFT JOIN users u ON u.id = a.reviewed_by ORDER BY a.id")]);
    }

    public function saveProcessing(Request $request, ?string $id = null): void
    {
        $fields = ['name', 'purpose', 'data_subjects', 'data_categories', 'lawful_basis', 'recipients', 'retention', 'security', 'transfers'];
        $d = $this->validate($request->only($fields), [
            'name' => 'required|max:150', 'purpose' => 'required|max:5000', 'data_subjects' => 'required|max:255', 'data_categories' => 'required|max:5000',
            'lawful_basis' => 'required|max:255', 'recipients' => 'max:5000', 'retention' => 'max:255', 'security' => 'max:5000', 'transfers' => 'max:255',
        ]);
        $reviewed = $request->input('reviewed') === '1';
        $row = array_map(static fn ($v) => $v === '' ? null : $v, $d) + ['status' => $reviewed ? 'reviewed' : 'draft', 'reviewed_by' => $reviewed ? Auth::id() : null, 'reviewed_on' => $reviewed ? local_now()->format('Y-m-d') : null];
        $db = Database::instance();
        if ($id) {
            $db->one('SELECT id FROM processing_activities WHERE id = ?', [(int) $id]) ?? Response::abort(404);
            $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
            $db->run("UPDATE processing_activities SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), (int) $id]);
        } else {
            $id = (string) $db->insert('processing_activities', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
        }
        AuditLogger::log('privacy.processing_saved', (int) $id, 'processing_activity', ['status' => $row['status']]);
        Session::flash('success', 'Saved.');
        Response::redirect('/privacy/processing#a' . (int) $id);
    }

    // ---------- breach register ----------

    public function breaches(Request $request): void
    {
        $this->view('privacy/breaches', ['pageTitle' => 'Data breach register', 'rows' => Database::instance()->all('SELECT * FROM breach_incidents ORDER BY status = \'closed\', discovered_at DESC')]);
    }

    /** Any staff member can report a suspected incident; the DPO/privacy team manages it. */
    public function reportIncident(Request $request): void
    {
        $d = $this->validate($request->only(['title', 'description', 'discovered_date', 'discovered_time']), [
            'title' => 'required|max:190', 'description' => 'required|max:5000', 'discovered_date' => 'required|date|not_future', 'discovered_time' => 'required|time',
        ], ['discovered_date' => 'Date discovered', 'discovered_time' => 'Time discovered']);
        $db = Database::instance();
        $id = $db->transaction(fn () => $db->insert('breach_incidents', [
            'ref' => 'INC-' . str_pad((string) \MediFlow\Services\Sequence::next('incident', $db), 4, '0', STR_PAD_LEFT),
            'title' => $d['title'], 'description' => $d['description'], 'discovered_at' => local_to_utc($d['discovered_date'] . ' ' . $d['discovered_time']),
            'reported_by' => Auth::id(), 'created_at' => now_utc(), 'updated_at' => now_utc(),
        ]));
        AuditLogger::log('privacy.incident_reported', $id, 'breach_incident');
        Session::flash('success', 'Thank you. The incident has been recorded and the data protection team will follow up. Do not delete any evidence.');
        Response::redirect(can('privacy.manage') ? '/privacy/breaches/' . $id : '/dashboard');
    }

    public function breach(Request $request, string $id): void
    {
        $b = Database::instance()->one("SELECT b.*, CONCAT(u.first_name, ' ', u.last_name) AS reporter FROM breach_incidents b LEFT JOIN users u ON u.id = b.reported_by WHERE b.id = ?", [(int) $id]) ?? Response::abort(404);
        $this->view('privacy/breach', ['pageTitle' => 'Incident ' . $b['ref'], 'b' => $b]);
    }

    public function updateBreach(Request $request, string $id): void
    {
        $db = Database::instance();
        $b = $db->one('SELECT * FROM breach_incidents WHERE id = ?', [(int) $id]) ?? Response::abort(404);
        $d = $this->validate($request->only(['title', 'description', 'data_categories', 'subjects_affected', 'risk', 'status', 'actions', 'occurred_date', 'authority_date', 'subjects_date']), [
            'title' => 'required|max:190', 'description' => 'required|max:5000', 'data_categories' => 'max:255', 'subjects_affected' => 'integer',
            'risk' => 'required|in:unknown,low,medium,high', 'status' => 'required|in:open,contained,closed', 'actions' => 'max:10000',
            'occurred_date' => 'date', 'authority_date' => 'date', 'subjects_date' => 'date',
        ]);
        if ($d['status'] === 'closed' && trim((string) $d['actions']) === '') {
            $this->failBack(['actions' => 'Record the actions taken before closing the incident.'], $d);
        }
        $date = static fn ($v) => $v ? local_to_utc($v . ' 12:00') : null;
        $db->run('UPDATE breach_incidents SET title = ?, description = ?, data_categories = ?, subjects_affected = ?, risk = ?, status = ?, actions = ?, occurred_at = ?, authority_notified_at = ?, subjects_notified_at = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [
            $d['title'], $d['description'], $d['data_categories'] ?: null, $d['subjects_affected'] !== '' ? (int) $d['subjects_affected'] : null, $d['risk'], $d['status'],
            $d['actions'] ?: null, $date($d['occurred_date']), $date($d['authority_date']), $date($d['subjects_date']), (int) $b['id'],
        ]);
        AuditLogger::log('privacy.incident_updated', (int) $b['id'], 'breach_incident', ['status' => $d['status'], 'risk' => $d['risk']]);
        Session::flash('success', 'Incident updated.');
        Response::redirect('/privacy/breaches/' . (int) $b['id']);
    }

    // ---------- retention ----------

    public function retention(Request $request): void
    {
        $this->view('privacy/retention', ['pageTitle' => 'Retention', 'review' => Retention::reviewReport(), 'result' => Session::get('_housekeeping')]);
        Session::forget('_housekeeping');
    }

    public function runHousekeeping(Request $request): void
    {
        Session::put('_housekeeping', Retention::housekeeping());
        Session::flash('success', 'Housekeeping complete.');
        Response::redirect('/privacy/retention');
    }

    // ---------- patient consents & exports ----------

    public function recordConsent(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $method = in_array($request->input('method'), ['in_person', 'paper', 'phone'], true) ? (string) $request->input('method') : 'in_person';
        $n = 0;
        foreach (array_keys(Consents::PURPOSES) as $purpose) {
            $n += (int) Consents::set((int) $patient['id'], $purpose, $request->input('consent_' . $purpose) === '1', $method, (string) $request->input('notes', ''));
        }
        Session::flash('success', $n ? 'Consent choices recorded.' : 'No changes.');
        Response::redirect('/patients/' . (int) $patient['id'] . '#consents');
    }

    /** Full record export — only after the requester's identity has been verified (logged with a reason). */
    public function export(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        if (!can('clinical.view')) {
            Response::abort(403, 'A full export includes clinical records and needs clinical access as well as privacy rights.');
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 5) {
            Session::flash('error', 'Give the reason / request reference for this export (e.g. DSR-00012, identity checked in person).');
            Response::redirect('/patients/' . (int) $patient['id'] . '#privacy');
        }
        AuditLogger::log('privacy.patient_exported', (int) $patient['id'], 'patient', ['scope' => 'full', 'reason' => mb_substr($reason, 0, 120)]);
        PatientExport::send((int) $patient['id'], 'full', $patient['patient_no']);
    }

    public function portalExport(Request $request): void
    {
        $p = PortalAuth::patient();
        AuditLogger::log('privacy.patient_exported', (int) $p['patient_id'], 'patient', ['scope' => 'portal', 'portal' => true]);
        PatientExport::send((int) $p['patient_id'], 'portal', $p['patient_no']);
    }

    public function portalConsents(Request $request): void
    {
        $pid = (int) PortalAuth::patientId();
        $n = 0;
        foreach (array_keys(Consents::PURPOSES) as $purpose) {
            $n += (int) Consents::set($pid, $purpose, $request->input('consent_' . $purpose) === '1', 'portal');
        }
        Session::flash('success', $n ? 'Your choices have been saved.' : 'No changes.');
        Response::redirect('/portal/profile#consents');
    }

    // ---------- unsubscribe (public link in future messages) ----------

    public function unsubscribe(Request $request, string $id, string $sig): void
    {
        if (!hash_equals(Consents::unsubscribeSignature((int) $id), $sig) || !Database::instance()->value('SELECT 1 FROM patients WHERE id = ?', [(int) $id])) {
            Response::abort(404, 'This unsubscribe link is not valid.');
        }
        $done = false;
        if ($request->isPost()) {
            Consents::set((int) $id, 'marketing', false, 'email_link');
            $done = true;
        }
        $this->view('privacy/unsubscribe', ['pageTitle' => 'Unsubscribe', 'done' => $done, 'id' => (int) $id, 'sig' => $sig], 'layouts/public');
    }
}
