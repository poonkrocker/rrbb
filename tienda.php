<?php
/**
 * tienda.php (raíz) — Redirección 301 hacia /tienda/ (unificado con subdominio tienda.arrabbiata.com.ar).
 */
$qs = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';
header('Location: tienda/' . $qs, true, 301);
exit;
