<?php

namespace App\Support;

class LoginAccounts
{
    /**
     * @return array<string, string> nama => hash password
     */
    public static function parse(?string $value): array
    {
        $accounts = [];

        foreach (explode(';', (string) $value) as $entry) {
            [$name, $hash] = array_pad(explode(':', trim($entry), 2), 2, '');

            if ($name !== '' && $hash !== '') {
                $accounts[$name] = $hash;
            }
        }

        return $accounts;
    }

    /**
     * @param  array<string, string>  $accounts
     */
    public static function serialize(array $accounts): string
    {
        $entries = [];

        foreach ($accounts as $name => $hash) {
            $entries[] = $name.':'.$hash;
        }

        return implode(';', $entries);
    }

    public static function hashFor(string $name): ?string
    {
        return self::parse(config('login.users'))[$name] ?? null;
    }

    /**
     * Penanda sesi. Berubah saat password diganti, sehingga sesi lama ikut keluar.
     */
    public static function fingerprint(string $hash): string
    {
        return hash_hmac('sha256', $hash, (string) config('app.key'));
    }
}
