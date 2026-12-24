<style>
    .logout-trigger {
        position: absolute; right: 16px; top: 50%; transform: translateY(-50%);
        display: flex; align-items: center; gap: 8px; padding: 5px 16px 5px 5px; cursor: pointer;
        font-size: 13px; font-weight: 700; color: #0d2014; border-radius: 999px;
        background: rgba(255,255,255,.62); border: 1px solid rgba(255,255,255,.85);
        backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
        box-shadow: 0 4px 20px rgba(10,35,18,.10), inset 0 1px 1px rgba(255,255,255,.9);
        transition: background .2s, color .2s;
    }
    .logout-trigger:hover { background: #fff; color: #9f1239; }
    .logout-icon {
        display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 999px;
        color: #fff; background: linear-gradient(135deg, #1b5e32, #134424); transition: background .2s;
    }
    .logout-trigger:hover .logout-icon { background: linear-gradient(135deg, #be123c, #881337); }
    .logout-dialog {
        margin: auto; width: min(340px, calc(100vw - 32px)); padding: 28px 24px 22px; text-align: center; color: #0d2014;
        border: 1.5px solid #fff; border-radius: 24px; background: rgba(255,255,255,.96);
        box-shadow: 0 24px 60px rgba(10,35,18,.28);
    }
    .logout-dialog::backdrop { background: rgba(13,32,20,.45); backdrop-filter: blur(6px); }
    .logout-dialog h2 { font-size: 18px; font-weight: 800; }
    .logout-dialog p { margin: 6px 0 20px; font-size: 13px; color: #52755e; }
    .logout-actions { display: flex; gap: 10px; }
    .logout-actions > * { flex: 1; }
    .logout-actions button {
        width: 100%; padding: 10px; font-size: 13px; font-weight: 700; cursor: pointer; border-radius: 12px; border: 1px solid transparent;
    }
    .logout-cancel { background: #f1f8f3; border-color: #d5e6da !important; color: #24432f; }
    .logout-confirm { background: linear-gradient(135deg, #be123c, #9f1239); color: #fff; }
    @media (max-width: 640px) {
        .logout-trigger { right: 10px; padding: 4px; }
        .logout-trigger span.logout-label { display: none; }
    }
</style>

<button type="button" class="logout-trigger" aria-label="Keluar" onclick="document.getElementById('logout-dialog').showModal()">
    <span class="logout-icon">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>
        </svg>
    </span>
    <span class="logout-label">Keluar</span>
</button>

<dialog id="logout-dialog" class="logout-dialog" aria-labelledby="logout-title">
    <h2 id="logout-title">Keluar dari akun?</h2>
    <p>Anda masuk sebagai <strong>{{ session('login.name') }}</strong>.</p>
    <div class="logout-actions">
        <form method="dialog"><button class="logout-cancel">Batal</button></form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="logout-confirm">Ya, keluar</button>
        </form>
    </div>
</dialog>
