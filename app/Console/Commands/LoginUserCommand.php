<?php

namespace App\Console\Commands;

use App\Support\LoginAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class LoginUserCommand extends Command
{
    protected $signature = 'login:user {name? : Username} {--hapus : Hapus akun ini} {--daftar : Tampilkan semua akun}';

    protected $description = 'Tambah, ganti password, atau hapus akun login (disimpan di .env)';

    public function handle(): int
    {
        $path = $this->laravel->environmentFilePath();
        $env = is_file($path) ? file_get_contents($path) : false;

        if ($env === false) {
            $this->error('File .env tidak ditemukan.');

            return self::FAILURE;
        }

        preg_match('/^LOGIN_USERS=(.*)$/m', $env, $match);
        $accounts = LoginAccounts::parse(trim($match[1] ?? '', " \t\r'\""));

        if ($this->option('daftar')) {
            $this->line($accounts === [] ? 'Belum ada akun.' : implode(PHP_EOL, array_keys($accounts)));

            return self::SUCCESS;
        }

        $name = (string) $this->argument('name');

        if (! preg_match('/^[A-Za-z0-9._-]{3,50}$/', $name)) {
            $this->error('Username 3-50 karakter: huruf, angka, titik, strip, atau garis bawah.');

            return self::FAILURE;
        }

        if ($this->option('hapus')) {
            if (! isset($accounts[$name])) {
                $this->error("Akun {$name} tidak ada.");

                return self::FAILURE;
            }

            unset($accounts[$name]);
        } else {
            $password = (string) $this->secret('Password (minimal 8 karakter, tidak terlihat saat diketik)');

            if (strlen($password) < 8) {
                $this->error('Password minimal 8 karakter.');

                return self::FAILURE;
            }

            if ($password !== (string) $this->secret('Ulangi password')) {
                $this->error('Password tidak sama.');

                return self::FAILURE;
            }

            $accounts[$name] = Hash::make($password);
        }

        // Kutip tunggal supaya tanda $ pada hash tidak ditafsirkan.
        $line = "LOGIN_USERS='".LoginAccounts::serialize($accounts)."'";

        $env = isset($match[0])
            ? str_replace($match[0], $line, $env)
            : rtrim($env)."\n\n".$line."\n";

        file_put_contents($path, $env);

        $this->info($this->option('hapus') ? "Akun {$name} dihapus." : "Akun {$name} disimpan.");
        $this->line('Jika konfigurasi di-cache (server), jalankan: php artisan config:cache');

        return self::SUCCESS;
    }
}
