<style>
    /* ===== Módulo Correo: marco tipo cliente de correo web ===== */
    .mc-shell { display: grid; grid-template-columns: 232px 1fr; gap: 12px; padding: 16px 20px 80px; min-height: calc(100vh - 70px); }
    .mc-side { display: flex; flex-direction: column; gap: 10px; }
    .mc-compose-btn { display: inline-flex; align-items: center; gap: 12px; align-self: flex-start; border: none; border-radius: 16px;
        background: var(--ei-primary-soft); color: var(--ei-text); font-weight: 600; font-size: 14px; padding: 16px 24px;
        box-shadow: 0 1px 2px rgba(0,0,0,.12); cursor: pointer; transition: box-shadow .15s; }
    .mc-compose-btn:hover { box-shadow: 0 2px 6px rgba(0,0,0,.2); }
    .mc-compose-btn i { font-size: 18px; color: var(--ei-primary); }
    .mc-accounts { display: flex; flex-direction: column; gap: 2px; border-bottom: 1px solid var(--ei-border); padding-bottom: 8px; margin-right: 8px; }
    .mc-accounts a { display: flex; align-items: center; gap: 10px; padding: 6px 12px; border-radius: 18px; color: var(--ei-text-soft); text-decoration: none; font-size: 13px; }
    .mc-accounts a span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mc-accounts a:hover { background: var(--ei-neutral-soft); }
    .mc-accounts a.active { background: var(--ei-neutral-soft); color: var(--ei-text); font-weight: 700; }
    .mc-folders a { display: flex; align-items: center; gap: 14px; padding: 6px 12px 6px 22px; border-radius: 0 18px 18px 0; margin-right: 8px;
        color: var(--ei-text); text-decoration: none; font-size: 14px; }
    .mc-folders a:hover { background: var(--ei-neutral-soft); }
    .mc-folders a.active { background: var(--ei-primary-soft); color: var(--ei-primary); font-weight: 700; }
    .mc-folders a.has-unread { font-weight: 700; }
    .mc-folder-name { flex: 1; }
    .mc-folder-count { font-size: 12px; }
    .mc-side-foot { margin-top: auto; border-top: 1px solid var(--ei-border); padding-top: 8px; display: flex; flex-direction: column; }
    .mc-side-foot a { color: var(--ei-text-soft); font-size: 13px; text-decoration: none; padding: 6px 22px; }
    .mc-side-foot a:hover { color: var(--ei-primary); }

    .mc-main { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
    .mc-searchbar { display: flex; align-items: center; gap: 10px; background: var(--ei-neutral-soft); border-radius: 24px; padding: 4px 8px 4px 18px; max-width: 720px; }
    .mc-searchbar:focus-within { background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.2); }
    .mc-searchbar input { flex: 1; border: none !important; background: transparent !important; outline: none; font-size: 15px; padding: 10px 0 !important; box-shadow: none !important; }
    .mc-panel { background: #fff; border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); min-height: 60vh; overflow: hidden; display: flex; flex-direction: column; }

    .mc-toolbar { display: flex; align-items: center; gap: 2px; padding: 6px 12px; border-bottom: 1px solid var(--ei-border); min-height: 48px; }
    .mc-toolbar .mc-spacer { flex: 1; }
    .mc-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 50%;
        border: none; background: transparent; color: var(--ei-text-soft); font-size: 16px; cursor: pointer; text-decoration: none; }
    .mc-icon-btn:hover { background: var(--ei-neutral-soft); color: var(--ei-text); }
    .mc-icon-btn:disabled { opacity: .35; cursor: default; background: transparent; }
    .mc-toolbar .mc-selection-only { display: none; }
    .mc-toolbar.has-selection .mc-selection-only { display: inline-flex; }
    .mc-range { font-size: 12px; color: var(--ei-text-soft); margin-right: 6px; white-space: nowrap; }

    .mc-list { width: 100%; border-collapse: collapse; }
    .mc-list tr { border-bottom: 1px solid #eef0f3; cursor: pointer; }
    .mc-list tr:hover { box-shadow: inset 1px 0 0 #dadce0, inset -1px 0 0 #dadce0, 0 1px 2px rgba(0,0,0,.15); position: relative; z-index: 1; }
    .mc-list tr.is-read { background: #f6f8fc; }
    .mc-list tr.is-selected { background: #c2dbff55; }
    .mc-list td { padding: 0 6px; height: 40px; font-size: 14px; white-space: nowrap; }
    .mc-list td.mc-check { width: 36px; padding-left: 14px; }
    .mc-list td.mc-star { width: 34px; }
    .mc-list td.mc-from { width: 200px; max-width: 200px; overflow: hidden; text-overflow: ellipsis; }
    .mc-list td.mc-subject { max-width: 0; width: 100%; overflow: hidden; text-overflow: ellipsis; }
    .mc-list td.mc-date { text-align: right; font-size: 12px; padding-right: 18px; width: 80px; }
    .mc-list tr:not(.is-read) .mc-from, .mc-list tr:not(.is-read) .mc-subject-text, .mc-list tr:not(.is-read) .mc-date { font-weight: 700; color: #202124; }
    .mc-list .mc-clip { color: var(--ei-text-soft); margin-left: 6px; }
    .mc-star-btn { border: none; background: none; padding: 4px; color: #b0b5bc; font-size: 16px; cursor: pointer; }
    .mc-star-btn.on { color: #f4b400; }
    .mc-check input, .mc-toolbar input[type=checkbox] { width: 16px !important; height: 16px !important; margin: 0 !important; padding: 0 !important;
        appearance: auto !important; -webkit-appearance: checkbox !important; background: none !important; border: none !important; box-shadow: none !important; cursor: pointer; }
    .mc-empty { padding: 60px 20px; text-align: center; color: var(--ei-text-soft); }
    .mc-empty i { font-size: 40px; display: block; margin-bottom: 8px; opacity: .5; }

    /* Lectura */
    .mc-read { padding: 8px 24px 24px 72px; }
    .mc-read h1 { font-size: 22px; font-weight: 400; margin: 12px 0 16px -52px; padding-left: 52px; word-break: break-word; }
    .mc-sender { display: flex; gap: 12px; align-items: flex-start; margin-left: -52px; }
    .mc-avatar { width: 40px; height: 40px; border-radius: 50%; background: var(--ei-primary); color: #fff; display: flex; align-items: center;
        justify-content: center; font-weight: 600; font-size: 17px; flex: 0 0 40px; text-transform: uppercase; }
    .mc-sender-meta { flex: 1; min-width: 0; font-size: 13px; color: var(--ei-text-soft); }
    .mc-sender-meta strong { color: #202124; font-size: 14px; }
    .mc-attachments { display: flex; flex-wrap: wrap; gap: 10px; margin: 16px 0 6px; }
    .mc-attachment { display: inline-flex; align-items: center; gap: 8px; border: 1px solid var(--ei-border); border-radius: 8px; padding: 8px 12px;
        font-size: 13px; color: var(--ei-text); text-decoration: none; max-width: 260px; }
    .mc-attachment:hover { background: var(--ei-neutral-soft); }
    .mc-attachment span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mc-reply-actions { display: flex; gap: 10px; margin-top: 20px; }
    .mc-pill { display: inline-flex; align-items: center; gap: 8px; border: 1px solid #747775; border-radius: 18px; background: #fff;
        padding: 8px 20px; font-size: 14px; color: #444746; cursor: pointer; }
    .mc-pill:hover { background: var(--ei-neutral-soft); }

    /* Ventana de redactar */
    .mc-window { position: fixed; right: 24px; bottom: 0; width: 560px; max-width: calc(100vw - 32px); height: 560px; max-height: calc(100vh - 80px);
        background: #fff; border-radius: 12px 12px 0 0; box-shadow: 0 8px 24px rgba(0,0,0,.28); z-index: 1060; display: flex; flex-direction: column; }
    .mc-window[hidden] { display: none; }
    .mc-window.is-min { height: auto; width: 300px; }
    .mc-window.is-min .mc-window-body { display: none; }
    .mc-window.is-max { right: 50%; bottom: 50%; transform: translate(50%, 50%); width: min(1000px, calc(100vw - 80px)); height: calc(100vh - 120px); border-radius: 12px; }
    .mc-window-head { display: flex; align-items: center; gap: 4px; background: #f2f6fc; border-radius: 12px 12px 0 0; padding: 8px 8px 8px 16px; cursor: pointer; }
    .mc-window-head strong { flex: 1; font-size: 14px; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mc-window-head button { border: none; background: none; width: 28px; height: 28px; border-radius: 50%; color: #444; }
    .mc-window-head button:hover { background: rgba(0,0,0,.08); }
    .mc-window-body { flex: 1; display: flex; flex-direction: column; min-height: 0; }
    .mc-window form { flex: 1; display: flex; flex-direction: column; min-height: 0; margin: 0; }
    .mc-field { display: flex; align-items: center; gap: 8px; border-bottom: 1px solid #eef0f3; padding: 0 16px; }
    .mc-field label { font-size: 14px; color: var(--ei-text-soft); margin: 0 !important; min-width: 34px; }
    .mc-field input { flex: 1; border: none !important; outline: none; padding: 9px 0 !important; font-size: 14px; background: transparent !important; box-shadow: none !important; }
    .mc-field .mc-link { border: none; background: none; color: var(--ei-text-soft); font-size: 13px; padding: 2px 4px; }
    .mc-field .mc-link:hover { color: var(--ei-text); text-decoration: underline; }
    .mc-format { display: flex; flex-wrap: wrap; gap: 1px; padding: 4px 10px; border-bottom: 1px solid #eef0f3; }
    .mc-format button, .mc-format label { border: none; background: none; width: 30px; height: 28px; border-radius: 4px; color: #444; font-size: 14px;
        display: inline-flex; align-items: center; justify-content: center; cursor: pointer; margin: 0; }
    .mc-format button:hover, .mc-format label:hover { background: var(--ei-neutral-soft); }
    .mc-format .mc-sep { width: 1px; background: var(--ei-border); margin: 4px 4px; }
    .mc-format input[type=color] { position: absolute; opacity: 0; width: 0; height: 0; }
    .mc-editor { flex: 1; overflow-y: auto; padding: 12px 16px; font-size: 14px; line-height: 1.45; outline: none; min-height: 120px; }
    .mc-editor blockquote { margin: 0 0 0 .8ex; border-left: 1px solid #ccc; padding-left: 1ex; color: #555; }
    .mc-editor .ei-signature { color: #555; }
    .mc-chips { display: flex; flex-wrap: wrap; gap: 6px; padding: 0 16px; }
    .mc-chips:empty { display: none; }
    .mc-chip { display: inline-flex; align-items: center; gap: 6px; background: var(--ei-neutral-soft); border-radius: 6px; padding: 5px 8px;
        font-size: 12px; margin-bottom: 6px; max-width: 240px; }
    .mc-chip span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mc-chip button { border: none; background: none; padding: 0 2px; color: #666; }
    .mc-window-foot { display: flex; align-items: center; gap: 4px; padding: 10px 16px 14px; }
    .mc-send { border: none; border-radius: 18px; background: var(--ei-primary, #1a56db); color: #fff; font-weight: 600; font-size: 14px; padding: 9px 24px; margin-right: 6px; }
    .mc-send:hover { filter: brightness(1.08); box-shadow: 0 1px 3px rgba(0,0,0,.3); }
    .mc-send:disabled { opacity: .7; }
    .mc-window-foot .mc-spacer { flex: 1; }

    @media (max-width: 900px) {
        .mc-shell { grid-template-columns: 1fr; padding: 10px; }
        .mc-side { flex-direction: row; flex-wrap: wrap; align-items: center; }
        .mc-folders { display: flex; flex-wrap: wrap; }
        .mc-side-foot { display: none; }
        .mc-list td.mc-from { width: 120px; max-width: 120px; }
        .mc-read { padding: 8px 14px 20px; }
        .mc-read h1, .mc-sender { margin-left: 0; padding-left: 0; }
        .mc-window { right: 0; width: 100vw; max-width: 100vw; height: calc(100vh - 60px); }
    }
</style>
