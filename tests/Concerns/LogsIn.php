<?php

namespace Tests\Concerns;

use App\Support\LoginAccounts;
use Illuminate\Support\Facades\Hash;

trait LogsIn
{
    protected function logIn(): void
    {
        $hash = Hash::make('rahasia123');
        config(['login.users' => 'tester:'.$hash]);

        $this->withSession(['login' => ['name' => 'tester', 'key' => LoginAccounts::fingerprint($hash)]]);
    }
}
