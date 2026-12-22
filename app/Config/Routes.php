<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('api/v1', static function (RouteCollection $routes): void {
    $routes->get('health', '\Modules\Pages\Controllers\Pages::health');
    $routes->get('services', '\Modules\Services\Controllers\Services::index');
    $routes->get('services/(:segment)', '\Modules\Services\Controllers\Services::show/$1');
    $routes->get('cities', '\Modules\City\Controllers\City::index');
    $routes->get('cities/(:segment)', '\Modules\City\Controllers\City::show/$1');
    $routes->get('pages/(:segment)', '\Modules\Pages\Controllers\Pages::pageByKey/$1');
    $routes->get('seo/redirects', '\Modules\Pages\Controllers\Pages::redirects');

    $routes->post('bookings', '\Modules\Contacts\Controllers\Contacts::create');
    $routes->get('blogs', '\Modules\Blog\Controllers\Blog::index');
    $routes->get('blogs/(:segment)', '\Modules\Blog\Controllers\Blog::show/$1');
    $routes->get('reviews', '\Modules\Reviews\Controllers\Reviews::index');
    $routes->post('reviews', '\Modules\Reviews\Controllers\Reviews::submit');
    $routes->get('media/file/(.*)', '\Modules\Gallery\Controllers\Gallery::file/$1');

    $routes->post('auth/login', '\Modules\Auth\Controllers\Auth::login');
    $routes->get('auth/me', '\Modules\Auth\Controllers\Auth::me');
    $routes->post('auth/logout', '\Modules\Auth\Controllers\Auth::logout');
    $routes->post('auth/account', '\Modules\Auth\Controllers\Auth::account');
    $routes->get('site', '\Modules\Settings\Controllers\Settings::published');

    $routes->get('install', '\Modules\Pages\Controllers\Install::form');
    $routes->post('install', '\Modules\Pages\Controllers\Install::run');

    $routes->group('admin', static function (RouteCollection $routes): void {
        $routes->get('backup', '\Modules\Pages\Controllers\Pages::backup');
        $routes->get('dashboard', '\Modules\Dashboard\Controllers\Dashboard::index');
        $routes->get('settings', '\Modules\Settings\Controllers\Settings::show');
        $routes->put('settings', '\Modules\Settings\Controllers\Settings::save');

        $routes->get('bookings', '\Modules\Contacts\Controllers\Contacts::index');
        $routes->get('bookings/export.csv', '\Modules\Contacts\Controllers\Contacts::export');
        $routes->get('bookings/(:num)', '\Modules\Contacts\Controllers\Contacts::show/$1');
        $routes->patch('bookings/(:num)', '\Modules\Contacts\Controllers\Contacts::update/$1');
        $routes->post('bookings/(:num)/notes', '\Modules\Contacts\Controllers\Contacts::note/$1');

        $routes->get('blogs', '\Modules\Blog\Controllers\Blog::adminIndex');
        $routes->get('blogs/categories', '\Modules\Blog\Controllers\Blog::categories');
        $routes->post('blogs/categories', '\Modules\Blog\Controllers\Blog::addCategory');
        $routes->delete('blogs/categories/(:num)', '\Modules\Blog\Controllers\Blog::removeCategory/$1');
        $routes->post('blogs', '\Modules\Blog\Controllers\Blog::create');
        $routes->post('blogs/render', '\Modules\Blog\Controllers\Blog::render');
        $routes->put('blogs/(:num)', '\Modules\Blog\Controllers\Blog::update/$1');
        $routes->delete('blogs/(:num)', '\Modules\Blog\Controllers\Blog::remove/$1');

        $routes->get('reviews', '\Modules\Reviews\Controllers\Reviews::adminIndex');
        $routes->post('reviews', '\Modules\Reviews\Controllers\Reviews::create');
        $routes->put('reviews/(:num)', '\Modules\Reviews\Controllers\Reviews::update/$1');
        $routes->delete('reviews/(:num)', '\Modules\Reviews\Controllers\Reviews::remove/$1');

        $routes->get('media', '\Modules\Gallery\Controllers\Gallery::index');
        $routes->post('media/upload', '\Modules\Gallery\Controllers\Gallery::upload');
        $routes->post('media/video-link', '\Modules\Gallery\Controllers\Gallery::link');
        $routes->patch('media/(:num)', '\Modules\Gallery\Controllers\Gallery::edit/$1');
        $routes->delete('media/(:num)', '\Modules\Gallery\Controllers\Gallery::remove/$1');
    });
});

// Everything else is a page of the website. This must stay last.
$routes->add('(.*)', '\Modules\Pages\Controllers\Site::page');
