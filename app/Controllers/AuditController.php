<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\AuditRepository;
use MediFlow\Services\AuditLogger;

final class AuditController extends Controller
{
    public function index(Request $request): void
    {
        $filters = [
            'action' => (string) $request->query('action', ''),
            'user'   => mb_substr((string) $request->query('user', ''), 0, 100),
            'from'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('from')) ? $request->query('from') : '',
            'to'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('to')) ? $request->query('to') : '',
        ];
        $page = max(1, (int) $request->query('page', 1));
        $repo = new AuditRepository();
        $result = $repo->search($filters, $page);

        $this->view('audit/index', [
            'pageTitle' => 'Audit log',
            'filters'   => $filters,
            'actions'   => $repo->actions(),
            'rows'      => $result['rows'],
            'total'     => $result['total'],
            'page'      => $page,
            'perPage'   => 50,
        ]);
    }

    public function verify(Request $request): void
    {
        $broken = AuditLogger::verifyChain();
        AuditLogger::log('audit.chain_verified', null, null, ['result' => $broken === null ? 'intact' : 'broken_at_' . $broken]);
        $broken === null
            ? Session::flash('success', 'Audit trail verified: no tampering detected.')
            : Session::flash('error', "Audit trail integrity check FAILED at entry #$broken. Records from that point may have been altered. Contact your system administrator.");
        Response::redirect('/audit');
    }
}
