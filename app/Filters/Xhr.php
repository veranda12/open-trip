<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Customer API writes must come from store.js (X-Requested-With). A cross-site form cannot set that header,
 * so a logged-in customer's session cannot be used by another site to book or change data (CSRF).
 * With the argument "customer" it also needs a logged-in customer.
 */
class Xhr implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $request->setLocale($request->getHeaderLine('X-Lang') === 'en' ? 'en' : 'id');
        if ($request->getHeaderLine('X-Requested-With') === '') {
            return service('response')->setStatusCode(400)->setJSON(['message' => lang('Site.badRequest')]);
        }
        if (in_array('customer', (array) $arguments, true) && ! \App\Libraries\Customers::current()) {
            return service('response')->setStatusCode(401)->setJSON(['message' => lang('Site.authNeedLogin')]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
