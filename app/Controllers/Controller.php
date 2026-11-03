<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Core\Validator;
use MediFlow\Core\View;

abstract class Controller
{
    protected function view(string $template, array $data = [], ?string $layout = 'layouts/app'): void
    {
        View::render($template, $data, $layout);
    }

    /** Validate or redirect back with errors and old input. */
    protected function validate(array $data, array $rules, array $labels = []): array
    {
        $v = Validator::make($data, $rules, $labels);
        if ($v->fails()) {
            $this->failBack($v->errors(), $data);
        }
        return $data;
    }

    protected function failBack(array $errors, array $input = [], string $message = 'Please correct the highlighted fields.'): never
    {
        Session::setErrors($errors);
        Session::setOld($input);
        Session::flash('error', $message);
        Response::back();
    }
}
