<?php

namespace App;

use Illuminate\Validation\ValidationException;

class VdoReceiver
{
    public function normalise(string $value): string
    {
        $parts = parse_url($value);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || strtolower($parts['host'] ?? '') !== 'vdo.ninja'
            || ($parts['path'] ?? '/') !== '/' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            $this->invalid();
        }
        $query = [];
        foreach (explode('&', $parts['query'] ?? '') as $parameter) {
            [$name, $content] = array_pad(explode('=', $parameter, 2), 2, '');
            $name = urldecode($name);
            if (array_key_exists($name, $query)) {
                $this->invalid();
            }
            $query[$name] = urldecode($content);
        }
        if (! preg_match('/^[a-zA-Z0-9_-]{1,128}$/', $query['view'] ?? '') || isset($query['push']) || isset($query['scene']) || isset($query['room'])) {
            $this->invalid();
        }
        $receiver = ['view' => $query['view']];
        foreach (['password', 'salt'] as $name) {
            if (array_key_exists($name, $query)) {
                if (strlen($query[$name]) > 256) {
                    $this->invalid();
                }
                $receiver[$name] = $query[$name];
            }
        }

        return 'https://vdo.ninja/?'.http_build_query([...$receiver, 'cleanoutput' => '', 'noaudio' => ''], '', '&', PHP_QUERY_RFC3986);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['receiver_url' => 'Use a supported VDO.Ninja receiver link for one stream. Sender, room and scene links are not supported here.']);
    }
}
