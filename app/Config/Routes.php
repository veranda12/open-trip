<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
// Public pages, rendered on the server so search engines can index each trip.
// Indonesian at the root, English under /en (Pages reads the language from the first segment).
$pages = static function ($routes) {
    $routes->get('trip', 'Pages::trips');
    $routes->get('trip/(:segment)', 'Pages::trip/$1');
    $routes->get('destinasi', 'Pages::destinations');
    $routes->get('open-trip/(:segment)', 'Pages::country/$1');
    $routes->get('private-trip', 'Pages::privates');
    $routes->get('custom-trip', 'Pages::custom');
    $routes->get('private', 'Pages::privateMoved'); // old link of the private trip page
    $routes->get('cek-pesanan', 'Pages::check');
    $routes->get('pesanan/(:segment)', 'Pages::booking/$1');
    $routes->get('masuk', 'Pages::login');
    $routes->get('daftar', 'Pages::register');
    $routes->get('lupa-password', 'Pages::forgot');
    $routes->get('reset-password', 'Pages::reset');
    $routes->get('verifikasi-email', 'Pages::verify');
    $routes->get('akun', 'Pages::account');
    $routes->get('faq', 'Pages::faq');
    $routes->get('bayar/(:segment)', 'Pages::pay/$1');
    $routes->get('akun/(pesanan|tiket|ulasan|favorit|poin|traveler|profil)', 'Pages::account/$1');
    $routes->get('tiket/cek/(:segment)', 'Pages::ticketCheck/$1');
    $routes->get('tiket/(:segment)/(:num)', 'Pages::ticketPdf/$1/$2');
};
$routes->get('/', 'Pages::home');
$pages($routes);
$routes->get('en', 'Pages::home');
$routes->group('en', $pages);
$routes->get('owner', 'Pages::owner');
$routes->get('auth/google', 'Auth::google');
$routes->get('auth/google/callback', 'Auth::callback');
$routes->get('sitemap.xml', 'Pages::sitemap');
$routes->get('robots.txt', 'Pages::robots');
$routes->set404Override('App\Controllers\Pages::notFound');

$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function ($routes) {
    $routes->get('data', 'Site::data');
    // booking, paying and traveller data need a customer account; browsing does not
    $routes->post('bookings', 'Site::createBooking', ['filter' => 'xhr:customer']);
    $routes->get('bookings/(:segment)', 'Site::booking/$1');
    $routes->post('bookings/(:segment)/participants', 'Site::participants/$1', ['filter' => 'xhr:customer']);
    $routes->post('bookings/(:segment)/review', 'Site::review/$1', ['filter' => 'xhr:customer']);
    $routes->post('bookings/(:segment)/cancel', 'Site::cancel/$1', ['filter' => 'xhr:customer']);
    $routes->post('bookings/(:segment)/pay', 'Payment::start/$1', ['filter' => 'xhr:customer']);
    $routes->post('bookings/(:segment)/pay/check', 'Payment::check/$1', ['filter' => 'xhr:customer']);
    // Midtrans calls this server to server (no session, no X-Requested-With); status is re-fetched from Midtrans
    $routes->post('midtrans/notify', 'Payment::notify');
    $routes->get('promo/(:segment)', 'Site::promo/$1');
    $routes->get('private/(:segment)', 'Site::privateAvailability/$1');
    $routes->post('waitlist', 'Site::waitlist');

    $routes->group('account', ['filter' => 'xhr'], static function ($routes) {
        $routes->post('register', 'Account::register');
        $routes->post('login', 'Account::login');
        $routes->post('forgot', 'Account::forgot');
        $routes->post('reset', 'Account::reset');
        $routes->post('verify', 'Account::verify');
    });
    $routes->group('account', ['filter' => 'xhr:customer'], static function ($routes) {
        $routes->post('logout', 'Account::logout');
        $routes->put('profile', 'Account::profile');
        $routes->put('password', 'Account::password');
        $routes->post('photo', 'Account::photo');
        $routes->delete('photo', 'Account::photoDelete');
        $routes->put('favorites/(:segment)', 'Account::favorite/$1');
        $routes->delete('favorites/(:segment)', 'Account::unfavorite/$1');
        $routes->post('travelers', 'Account::travelerSave');
        $routes->put('travelers/(:num)', 'Account::travelerSave/$1');
        $routes->delete('travelers/(:num)', 'Account::travelerDelete/$1');
    });

    $routes->post('owner/login', 'Owner::login');
    $routes->post('owner/logout', 'Owner::logout');

    $routes->group('owner', ['filter' => 'ownerauth'], static function ($routes) {
        $routes->get('data', 'Owner::data');
        $routes->put('packages/(:segment)', 'Owner::savePackage/$1');
        $routes->delete('packages/(:segment)', 'Owner::deletePackage/$1');
        $routes->put('destinations/(:segment)', 'Owner::saveDestination/$1');
        $routes->delete('destinations/(:segment)', 'Owner::deleteDestination/$1');
        $routes->put('bookings/(:segment)/status', 'Owner::bookingStatus/$1');
        $routes->put('bookings/(:segment)/price', 'Owner::privatePrice/$1');
        $routes->put('bookings/(:segment)/reject', 'Owner::rejectBooking/$1');
        $routes->put('custom/(:segment)', 'Owner::saveCustom/$1');
        $routes->delete('custom/(:segment)', 'Owner::deleteCustom/$1');
        $routes->post('custom-demo', 'Owner::customDemo');
        $routes->get('geo', 'Owner::geo');
        $routes->get('geo/(:segment)/regions', 'Owner::geoRegions/$1');
        $routes->get('geo/(:segment)/cities', 'Owner::geoCities/$1');
        $routes->put('settings', 'Owner::settings');
        $routes->post('notify-test', 'Owner::notifyTest');
        $routes->post('reset', 'Owner::reset');
        $routes->post('upload', 'Owner::upload');
        $routes->put('faqs/(:num)', 'Owner::saveFaq/$1');
        $routes->delete('faqs/(:num)', 'Owner::deleteFaq/$1');
        $routes->put('faqs/(:num)/move', 'Owner::moveFaq/$1');
        $routes->put('promos/(:segment)', 'Owner::savePromo/$1');
        $routes->delete('promos/(:segment)', 'Owner::deletePromo/$1');
        $routes->put('waitlist/(:num)', 'Owner::waitStatus/$1');
        $routes->delete('waitlist/(:num)', 'Owner::deleteWait/$1');
        $routes->put('reviews/(:num)', 'Owner::reviewApproved/$1');
        $routes->delete('reviews/(:num)', 'Owner::deleteReview/$1');
    });
});
