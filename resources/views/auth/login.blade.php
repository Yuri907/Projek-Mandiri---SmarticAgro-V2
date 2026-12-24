<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — Smartic Agro</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif; color: #0d2014; -webkit-font-smoothing: antialiased;
            background: #e8f7ec url('{{ asset('images/background.webp') }}') center / cover no-repeat fixed;
        }
        .shell {
            width: 100%; max-width: 920px; display: grid; grid-template-columns: 1.1fr 1fr; gap: 14px; padding: 14px;
            border-radius: 30px; background: rgba(255,255,255,.48); border: 1.5px solid rgba(255,255,255,.78);
            backdrop-filter: blur(28px) saturate(180%); -webkit-backdrop-filter: blur(28px) saturate(180%);
            box-shadow: 0 16px 40px -6px rgba(10,35,18,.14), inset 0 1.5px 1px rgba(255,255,255,.95);
        }
        .hero {
            position: relative; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; gap: 32px; padding: 72px 32px;
            border-radius: 22px; color: #fff; background: linear-gradient(150deg, rgba(30,112,57,.94), rgba(19,68,36,.96));
            box-shadow: 0 8px 24px rgba(19,68,36,.30);
        }
        .brand { position: absolute; top: 32px; left: 32px; display: flex; align-items: center; gap: 12px; font-size: 17px; font-weight: 800; }
        .brand img { width: 40px; height: 40px; border-radius: 10px; box-shadow: 0 0 0 1px rgba(255,255,255,.35); }
        .hero h2 { font-size: 30px; line-height: 1.2; font-weight: 800; letter-spacing: -.02em; }
        .hero p { margin-top: 12px; font-size: 13px; line-height: 1.6; color: #d8f8de; }
        .panel {
            display: flex; flex-direction: column; justify-content: center; padding: 36px 32px;
            border-radius: 22px; background: rgba(255,255,255,.82); border: 1.5px solid #fff;
        }
        h1 { font-size: 22px; font-weight: 800; letter-spacing: -.02em; }
        .sub { margin: 4px 0 24px; font-size: 13px; color: #52755e; }
        label { display: block; margin-bottom: 6px; font-size: 12px; font-weight: 700; color: #24432f; }
        .field { position: relative; margin-bottom: 16px; }
        input {
            width: 100%; padding: 12px 14px; font: inherit; font-size: 14px; font-weight: 500; color: #0d2014;
            background: #fff; border: 1px solid #d5e6da; border-radius: 14px; transition: border-color .2s, box-shadow .2s;
        }
        input:focus { outline: none; border-color: #1e7039; box-shadow: 0 0 0 3px rgba(30,112,57,.18); }
        #password { padding-right: 52px; }
        .toggle {
            position: absolute; top: 50%; right: 8px; transform: translateY(-50%); padding: 5px 10px; cursor: pointer;
            display: flex; color: #52755e; background: transparent; border: 0; border-radius: 9px;
        }
        .toggle:hover { color: #15552b; background: #eafaf0; }
        .toggle .eye-off, .toggle[aria-pressed="true"] .eye-open { display: none; }
        .toggle[aria-pressed="true"] .eye-off { display: block; }
        .submit {
            width: 100%; margin-top: 6px; padding: 13px; font: inherit; font-size: 14px; font-weight: 700; color: #fff; cursor: pointer;
            border: 0; border-radius: 14px; background: linear-gradient(135deg, #1b5e32, #134424);
            box-shadow: 0 4px 14px rgba(19,68,36,.40); transition: filter .2s, transform .1s;
        }
        .submit:hover { filter: brightness(1.12); }
        .submit:active { transform: scale(.98); }
        button:focus-visible { outline: 2px solid #1e7039; outline-offset: 2px; }
        .alert {
            margin-bottom: 18px; padding: 10px 14px; font-size: 13px; font-weight: 600; border-radius: 12px;
            color: #9f1239; background: #ffe4e6; border: 1px solid #fecdd3;
        }
        @media (max-width: 760px) {
            .shell { grid-template-columns: 1fr; max-width: 420px; }
            .hero { gap: 16px; padding: 22px; }
            .brand { position: static; }
            .hero h2 { font-size: 21px; }
            .hero p { display: none; }
            .panel { padding: 26px 22px; }
        }
    </style>
</head>
<body>
    <main class="shell">
        <section class="hero">
            <div class="brand">
                <img src="{{ asset('favicon.svg') }}" alt="">
                <span>Smartic Agro</span>
            </div>
            <div>
                <h2>Pantau lahan dari satu layar</h2>
                <p>Sebaran titik sampel di peta, kondisi tanah dan udara terbaru, serta riwayat data yang bisa diunduh.</p>
            </div>
        </section>

        <section class="panel">
            <h1>Selamat datang</h1>
            <p class="sub">Masuk untuk melihat data pemantauan.</p>

            @if ($errors->any())
                <p class="alert" role="alert">{{ $errors->first() }}</p>
            @elseif (! $hasAccounts)
                <p class="alert" role="alert">Belum ada akun. Buat dulu dengan: php artisan login:user nama</p>
            @endif

            <form method="POST" action="{{ route('login.store') }}">
                @csrf
                <label for="username">Username</label>
                <div class="field">
                    <input id="username" name="username" type="text" value="{{ old('username') }}" autocomplete="username" placeholder="Masukkan username" required autofocus>
                </div>

                <label for="password">Password</label>
                <div class="field">
                    <input id="password" name="password" type="password" autocomplete="current-password" placeholder="Masukkan password" required>
                    <button type="button" class="toggle" id="toggle-password" aria-controls="password" aria-label="Tampilkan password" aria-pressed="false">
                        <svg class="eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.6 5.1A10.9 10.9 0 0 1 12 5c6.500 0 10 7 10 7a18 18 0 0 1-2.2 3.200M6.600 6.600A17.500 17.500 0 0 0 2 12s3.500 7 10 7a10.500 10.500 0 0 0 5.400-1.500"/><path d="M9.900 9.900a3 3 0 0 0 4.200 4.200"/><path d="m2 2 20 20"/></svg>
                    </button>
                </div>

                <button type="submit" class="submit">Masuk</button>
            </form>
        </section>
    </main>

    <script>
        document.getElementById('toggle-password').addEventListener('click', function () {
            const input = document.getElementById('password');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            this.setAttribute('aria-pressed', String(show));
            this.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
        });
    </script>
</body>
</html>
