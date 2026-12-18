<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\TripException;
use App\Libraries\Trips;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

abstract class BaseApi extends BaseController
{
    /** Language of the page that called (store.js sends X-Lang), for customer-facing messages. */
    protected function lang(): string
    {
        $lang = $this->request->getHeaderLine('X-Lang') === 'en' ? 'en' : 'id';
        $this->request->setLocale($lang);

        return $lang;
    }

    protected function trips(): Trips
    {
        return new Trips();
    }

    protected function body(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : [];
    }

    protected function ok(array $data = ['ok' => true]): ResponseInterface
    {
        return $this->response->setJSON($data);
    }

    protected function error(string $message, int $status = 400): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['message' => $message]);
    }

    /** Runs a write and turns failures into a JSON message the page can show in its toast. */
    protected function attempt(callable $fn): ResponseInterface
    {
        try {
            return $fn();
        } catch (TripException $e) {
            return $this->error($e->getMessage(), $e->status);
        } catch (Throwable $e) {
            log_message('error', '[api] {msg} {file}:{line}', ['msg' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);

            return $this->error(lang('Site.serverError'), 500);
        }
    }
}
