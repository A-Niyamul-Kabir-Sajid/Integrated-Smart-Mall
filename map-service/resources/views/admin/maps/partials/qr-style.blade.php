{{-- Styles of the QR codes pages (ISM-193, ISM-196): codes on their colour, and the real-size signs to print. --}}
<style>
    .qr { width:120px; height:120px; border-radius:6px; overflow:hidden; background:#fff; }
    .qr svg { width:100%; height:100%; display:block; }
    .qr-big { width:min(100%, 72vh); aspect-ratio:1; height:auto; margin:0 auto; border-radius:10px; }
    .badges { display:flex; flex-wrap:wrap; gap:4px; margin-top:4px; }
    .swatch { display:inline-block; width:12px; height:12px; border-radius:3px; border:1px solid var(--in-line); vertical-align:-2px; }
    .qr-settings { display:grid; grid-template-columns:1fr 1fr; gap:24px; }
    .qr-settings h2 { margin-top:0; }
    .colour-form input[type=color] { width:48px; height:32px; padding:2px; vertical-align:middle; }
    .verdict { display:block; font-size:12px; margin-top:4px; color:var(--in-green); }
    .verdict.bad { color:var(--in-red); }
    .facts { display:grid; grid-template-columns:max-content 1fr; gap:8px 18px; margin:0 0 12px; }
    .facts dt { color:var(--in-muted); }
    .facts dd { margin:0; }
    .facts dd .badge { margin-right:4px; }
    .qr-row-actions { display:inline-flex; align-items:center; justify-content:flex-end; gap:8px; flex-wrap:nowrap; }
    .qr-menu { position:relative; display:inline-block; text-align:left; }
    .qr-menu > summary { list-style:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; user-select:none; white-space:nowrap; }
    .qr-menu > summary::-webkit-details-marker { display:none; }
    .qr-menu[open] > summary { border-color:var(--in-primary); background:var(--in-primary-soft); color:var(--in-primary-strong); }
    .qr-menu-list {
        position:absolute;
        right:0;
        top:calc(100% + 6px);
        z-index:40;
        min-width:190px;
        background:var(--in-surface, #fff);
        border:1px solid var(--in-line, #d9e2ec);
        border-radius:10px;
        box-shadow:0 10px 28px rgba(15, 23, 42, .14);
        padding:6px;
        display:flex;
        flex-direction:column;
        gap:2px;
    }
    .qr-menu-list form { display:block; margin:0; }
    .qr-menu-list button {
        width:100%;
        justify-content:flex-start;
        text-align:left;
        border:0;
        border-radius:7px;
        background:transparent;
        padding:7px 10px;
        font-size:13px;
        font-weight:500;
        box-shadow:none;
    }
    .qr-menu-list button:hover { background:var(--in-surface-2, #f1f5f9); border-color:transparent; }
    .qr-menu-list button.danger { color:var(--in-red, #b91c1c); }
    .qr-menu-list button.danger:hover { background:var(--in-red-soft, #fef2f2); }
    .qr-menu-sep { height:1px; margin:4px 4px; background:var(--in-line, #e2e8f0); }
    @media (max-width: 800px) {
        .qr-settings { grid-template-columns:1fr; }
        .qr-row-actions { justify-content:flex-start; flex-wrap:wrap; }
        .qr-menu-list { position:static; margin-top:6px; box-shadow:none; }
    }
    .print-only { display:none; }
    .signs { display:none; }
    @media print {
        @page { margin:8mm; }
        header, .actions, .no-print, .flash { display:none !important; }
        body, .card { background:#fff !important; color:#000 !important; border:0 !important; }
        .print-only { display:block; }
        tr { break-inside:avoid; }
        body.print-signs main > :not(.signs) { display:none !important; }
        body.print-signs .signs { display:block; }
        body.print-one .sign:not(.printing) { display:none !important; }
        .sign { break-after:page; text-align:center; color:#000; font:16px/1.4 system-ui, sans-serif; }
        .sign:last-child, body.print-one .sign.printing { break-after:auto; }
        .sign-qr svg { display:block; margin:0 auto; }
        .sign-code { font-size:30px; font-weight:700; margin:10px 0 2px; }
        .sign-note { font-size:12px; margin-top:14px; }
    }
</style>
