<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>IWQM ByetHost Receive Test</title>
<style>
body{font-family:Arial,sans-serif;max-width:820px;margin:40px auto;padding:0 18px;line-height:1.5}button{padding:12px 18px;background:#008c3a;color:white;border:0;border-radius:8px;cursor:pointer}pre{white-space:pre-wrap;background:#f3f6f4;padding:16px;border-radius:8px;border:1px solid #d8e5dc}code{background:#eef4f0;padding:2px 5px;border-radius:4px}
</style>
</head>
<body>
<h1>IWQM ByetHost Browser POST Test</h1>
<p>Admin-only diagnostic. This sends a Station 1 JSON reading to <code>api/receive.php</code> from your browser.</p>
<button id="run">Send Test Reading</button>
<pre id="out">Ready.</pre>
<script>
document.getElementById('run').onclick=async()=>{
 const out=document.getElementById('out');
 out.textContent='Sending...';
 const payload={api_key:'IWQM_STN-001',station_code:'ST-001',reading_no:1,ph:7.20,temperature:28.10,turbidity:12,tds:320,battery_voltage:12.6,wifi_rssi:-55,api_source:'Browser ByetHost Test',remarks:'Admin browser POST diagnostic'};
 try{
   const r=await fetch('api/receive.php',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-API-Key':'IWQM_STN-001'},body:JSON.stringify(payload),cache:'no-store'});
   const text=await r.text();
   out.textContent='HTTP '+r.status+'\n\n'+text;
 }catch(e){ out.textContent='ERROR: '+e.message; }
};
</script>
</body>
</html>
