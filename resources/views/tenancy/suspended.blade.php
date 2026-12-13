<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $tenant->name }} — not available</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f4f5f8;color:#1f2430;display:grid;place-items:center;min-height:100vh;margin:0}
.box{background:#fff;border:1px solid #e3e6ee;border-radius:12px;padding:2rem 2.25rem;max-width:460px;text-align:center}h1{font-size:1.25rem;margin:0 0 .5rem}p{color:#636b7c;margin:.25rem 0}</style></head>
<body><div class="box"><h1>{{ $tenant->name }}</h1>
<p>{{ $tenant->status === 'suspended' ? 'This site is temporarily unavailable.' : 'This site is being set up.' }}</p>
<p>Please contact your system provider.</p></div></body></html>
