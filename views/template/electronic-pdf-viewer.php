<?php if (!isset($title,$source,$number)) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?></title>
  <link rel="icon" href="../../favicon.ico?v=951e0ae0c243" type="image/x-icon">
  <style>
    body { margin:0; display:flex; flex-direction:column; height:100vh; height:100dvh; background:#243b44; color:white; font:14px system-ui,sans-serif }
    header { padding:8px 16px; border-top:3px solid #ff8716; display:flex; flex-wrap:wrap; gap:8px; align-items:center; justify-content:space-between }
    a { color:white; padding:6px 10px; border:1px solid #93acb6; border-radius:4px; text-decoration:none }
    a:hover,a:focus-visible { background:white; color:#142d38 }
    iframe { border:0; width:100%; flex:1; min-height:0 }
  </style>
</head>
<body>
  <header>
    <strong><?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?></strong>
    <a href="<?= htmlspecialchars($source,ENT_QUOTES,'UTF-8') ?>" download="<?= htmlspecialchars($number,ENT_QUOTES,'UTF-8') ?>.pdf">Descargar PDF</a>
  </header>
  <iframe title="Comprobante electrónico" src="<?= htmlspecialchars($source,ENT_QUOTES,'UTF-8') ?>"></iframe>
</body>
</html>
