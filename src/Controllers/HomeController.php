<?php
declare(strict_types=1);

namespace App\Controllers;

final class HomeController extends Controller
{
    public function index(): void
    {
        $user = $this->requireUser();
        \App\Session::set('back_to', ['path' => '/', 'label' => t('nav.home')]);
        $this->view('home', ['title' => t('home.title'), 'user' => $user]);
    }
}
