<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use DateTimeImmutable;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Reports\ReportService;
use MediFlow\Services\AuditLogger;

final class ReportController extends Controller
{
    public function index(Request $request): void
    {
        $available = $this->available();
        $key = (string) $request->query('report', '');
        [$from, $to] = $this->period($request);
        $result = null;
        if ($key !== '') {
            if (!isset($available[$key])) {
                Response::abort(403, 'You do not have access to this report.');
            }
            $result = (new ReportService())->run($key, $from, $to);
            AuditLogger::log('report.viewed', null, 'report', ['report' => $key, 'from' => $from, 'to' => $to]);
        }
        $this->view('reports/index', [
            'pageTitle' => $key !== '' ? ReportService::REPORTS[$key][0] : 'Reports',
            'available' => $available, 'key' => $key, 'from' => $from, 'to' => $to, 'result' => $result,
        ], $request->query('print') === '1' && $result ? 'layouts/print' : 'layouts/app');
    }

    /** CSV that Excel opens correctly (UTF-8 BOM) and that cannot execute formulas. */
    public function export(Request $request): void
    {
        $available = $this->available();
        $key = (string) $request->query('report', '');
        if (!isset($available[$key])) {
            Response::abort(403, 'You do not have access to this report.');
        }
        [$from, $to] = $this->period($request);
        $result = (new ReportService())->run($key, $from, $to);
        AuditLogger::log('report.exported', null, 'report', ['report' => $key, 'from' => $from, 'to' => $to, 'rows' => count($result['rows'])]);

        $name = preg_replace('/[^a-z0-9_]/', '', $key) . '_' . $from . '_to_' . $to . '.csv';
        header_remove('Pragma');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: private, no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [hospital_name() . ' — ' . ReportService::REPORTS[$key][0], "$from to $to", 'Generated ' . local_now()->format('Y-m-d H:i')]);
        fputcsv($out, $result['columns']);
        foreach (array_merge($result['rows'], $result['totals'] ? [$result['totals']] : []) as $row) {
            fputcsv($out, array_map(fn ($v, $i) => $this->cell($v, in_array($i, $result['money'], true)), $row, array_keys($row)));
        }
        fclose($out);
        exit;
    }

    private function cell(mixed $v, bool $money): string
    {
        if ($money && is_int($v)) {
            return minor_to_input($v);
        }
        $s = (string) $v;
        // Spreadsheet formula injection: a cell starting with = + - @ (or tab/CR) would be executed by Excel.
        if ($s !== '' && !is_numeric($s) && strpbrk($s[0], "=+-@\t\r") !== false) {
            $s = "'" . $s;
        }
        return $s;
    }

    private function available(): array
    {
        $out = [];
        foreach (ReportService::REPORTS as $k => [$title, $desc, $perms]) {
            if (array_reduce($perms, static fn ($ok, $p) => $ok && can($p), true)) {
                $out[$k] = [$title, $desc];
            }
        }
        return $out;
    }

    /** @return array{0:string,1:string} validated local dates, max 366 days, default last 30 days */
    private function period(Request $request): array
    {
        $to = valid_date($request->query('to')) ? (string) $request->query('to') : local_now()->format('Y-m-d');
        $from = valid_date($request->query('from')) ? (string) $request->query('from') : (new DateTimeImmutable($to))->modify('-29 days')->format('Y-m-d');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 366) {
            $from = (new DateTimeImmutable($to))->modify('-366 days')->format('Y-m-d');
        }
        return [$from, $to];
    }
}
