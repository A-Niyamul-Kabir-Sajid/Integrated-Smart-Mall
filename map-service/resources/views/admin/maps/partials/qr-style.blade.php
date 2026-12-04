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
    @media (max-width: 800px) { .qr-settings { grid-template-columns:1fr; } }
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
