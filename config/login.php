<?php

return [
    /*
    | Akun yang boleh masuk, format: "nama:hash;nama2:hash2".
    | Jangan diisi manual, pakai: php artisan login:user {nama}
    */
    'users' => env('LOGIN_USERS', ''),
];
