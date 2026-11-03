<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\BrandingService;
use MediFlow\Services\SettingsService;

final class SettingsController extends Controller
{
    public function edit(Request $request): void
    {
        $values = [];
        foreach (SettingsService::profileFields() as $field => [$key]) {
            $values[$field] = old($field, (string) setting($key, ''));
        }
        $this->view('settings/edit', [
            'pageTitle' => 'Hospital settings',
            'values'    => $values,
            'hasLogo'   => (bool) BrandingService::logoPath((string) setting('hospital.logo')),
        ]);
    }

    public function update(Request $request): void
    {
        $fields = SettingsService::profileFields();
        $rules = $labels = [];
        foreach ($fields as $f => [, $rule, $label]) {
            $rules[$f] = $rule;
            $labels[$f] = $label;
        }
        $input = $this->validate($request->only(array_keys($fields)), $rules, $labels);

        $values = [];
        foreach ($fields as $f => [$key]) {
            $values[$key] = $input[$f] === '' ? null : $input[$f];
        }

        if ($file = $request->file('logo')) {
            try {
                $old = setting('hospital.logo');
                $values['hospital.logo'] = BrandingService::storeLogo($file);
                BrandingService::deleteLogo($old);
            } catch (\RuntimeException $e) {
                $this->failBack(['logo' => $e->getMessage()], $input);
            }
        }

        $changed = SettingsService::setMany($values, Auth::id());
        if ($changed) {
            AuditLogger::log('settings.updated', null, 'settings', ['keys' => $changed]);
        }
        Session::flash('success', $changed ? 'Hospital settings saved.' : 'No changes to save.');
        Response::redirect('/settings');
    }

    public function removeLogo(Request $request): void
    {
        BrandingService::deleteLogo(setting('hospital.logo'));
        SettingsService::setMany(['hospital.logo' => null], Auth::id());
        AuditLogger::log('settings.updated', null, 'settings', ['keys' => ['hospital.logo']]);
        Session::flash('success', 'Logo removed.');
        Response::redirect('/settings');
    }
}
