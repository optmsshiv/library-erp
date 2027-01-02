<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once __DIR__ . '/core/tenant.php';

// This one line resolves the subdomain and connects to the right DB
$db = Tenant::db();
$info = Tenant::info();

if (empty($_SESSION['staff_id'])) {
    header('Location: login');
    exit;
}

$staffName = htmlspecialchars($_SESSION['staff_name'] ?? 'Admin');
$staffRole = htmlspecialchars(ucfirst($_SESSION['staff_role'] ?? 'staff'));
$staffInitials = strtoupper(implode('', array_map(fn($p) => $p[0] ?? '', array_filter(array_slice(explode(' ', $_SESSION['staff_name'] ?? 'A'), 0, 2)))));

// ── Branches (one database per branch; admins can switch) ──
$branchList      = Tenant::branches();
$curBranch       = Tenant::currentBranch();
$canSwitchBranch = in_array($_SESSION['staff_role'] ?? '', ['admin', 'super_admin'], true) && count($branchList) > 1;
if (empty($_SESSION['branch_csrf'])) { $_SESSION['branch_csrf'] = bin2hex(random_bytes(16)); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#3d6ff0">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="LibraryERP">
    <title>OPTMS Tech ERP v6</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        /* ── GOOGLE MATERIAL SYMBOLS HELPER ── */
        .mi{font-family:'Material Symbols Outlined';font-style:normal;font-size:18px;line-height:1;display:inline-flex;align-items:center;justify-content:center;vertical-align:middle;user-select:none;font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24}
        .mi.fill{font-variation-settings:'FILL' 1,'wght' 400,'GRAD' 0,'opsz' 24}
        .mi.sm{font-size:14px}.mi.lg{font-size:22px}.mi.xl{font-size:28px}

        :root{
            --bg:#f0f4fb;
            --sf:#ffffff;
            --sf2:#f5f7fc;
            --sf3:#eaeffa;
            --br:#e2e7f0;
            --br2:#ccd3e0;
            --ac:#3d6ff0;--ac2:#2d5de0;
            --em:#16a34a;--ro:#dc2626;--or:#ea580c;
            --gd:#d97706;--gd2:#b45309;
            --vi:#7c3aed;--sk:#0284c7;
            --wa:#25d366;--wa2:#128c7e;
            --tx:#0f172a;--tx2:#334155;--tx3:#64748b;
            --c-blue:#eff4ff;--cb:#bfcffd;
            --c-green:#f0fdf4;--cg:#bbf7d0;
            --c-rose:#fff1f2;--cr:#fecdd3;
            --c-amber:#fffbeb;--ca2:#fde68a;
            --c-purple:#faf5ff;--cp:#e9d5ff;
            --c-sky:#f0f9ff;--cs:#bae6fd;
            --c-orange:#fff7ed;--co:#fed7aa;
            --c-teal:#f0fdfa;--ct:#99f6e4;
            --fd:'Inter',sans-serif;
            --fb:'Inter',sans-serif;
            --fm:'Inter',sans-serif;
            --r:14px;--r2:9px;
            --sh:0 1px 4px rgba(15,23,42,.06),0 4px 14px rgba(15,23,42,.05);
            --sh2:0 8px 32px rgba(15,23,42,.12),0 2px 8px rgba(15,23,42,.06);
        }
        *{margin:0;padding:0;box-sizing:border-box}
        /* Tailwind preflight is disabled (corePlugins.preflight:false) so border-* utilities,
           which only set border-width, have no border-style to fall back on and stay invisible.
           This restores just that piece of preflight without touching anything else. */
        *,*::before,*::after{border-width:0;border-style:solid;border-color:currentColor}
        table{background:#fff}
        body{font-family:var(--fb);font-size:16px;background:var(--bg);color:var(--tx);min-height:100vh;overflow-x:hidden;line-height:1.6}

        /* ── Sidebar/Topbar — now Tailwind. Only keeping JS-driven active state + badge colors ── */
        .ni{position:relative}
        .ni.active{background:rgba(37,99,235,.10);color:#004ac6;font-weight:600}
        .ni.active::before{content:'';position:absolute;left:0;top:6px;bottom:6px;width:3px;background:#004ac6;border-radius:0 3px 3px 0}
        .ni:hover{background:rgba(231,238,255,.7);color:#111c2d}
        .nbadge{background:var(--ro);color:#fff;font-size:9px;font-weight:700;padding:1px 6px;border-radius:20px;min-width:17px;text-align:center;flex-shrink:0}
        .nbadge.g{background:var(--em)}.nbadge.y{background:var(--gd)}.nbadge.wa{background:var(--wa)}.nbadge.or{background:var(--or)}

        /* ── Sidebar group/submenu structure ── */
        .grp{margin-bottom:2px}
        .grp-hd{display:flex;align-items:center;gap:11px;padding:8px 9px;border-radius:8px;cursor:pointer;font-weight:600;font-size:12px;line-height:16px;font-family:var(--fb);color:var(--tx2);transition:background .12s}
        .grp-hd:hover{background:var(--sf2)}
        .grp-hd .ni-ic{font-size:17px;flex-shrink:0}
        .grp-hd .chev{margin-left:auto;font-size:16px;transition:transform .2s;flex-shrink:0;color:var(--tx3)}
        .grp.open>.grp-hd .chev{transform:rotate(180deg)}
        .grp .sub{max-height:0;overflow:hidden;opacity:0;transition:max-height .32s cubic-bezier(.4,0,.2,1),opacity .22s ease;margin:0 0 0 20px;padding-left:10px;border-left:2px solid var(--br)}
        .grp.open .sub{opacity:1}
        .grp.open .sub.settled{max-height:none;overflow:visible}
        .grp .sub .ni{padding:6px 9px}
        .grp .sub .ni .ni-ic{font-size:15px}

        /* ── Pastel-dark sidebar theme ── */
        .sb{background:#242b45!important;border-color:#313a5c!important}
        .sb .border-outline-variant{border-color:#313a5c!important}
        .sb .bg-primary-container{background:#323c63!important}
        .sb .text-on-surface{color:#eef1fb!important}
        .sb .text-outline{color:#6b76a2!important}
        .sb .bg-surface-container{background:#2c3454!important}
        .sb .ni{color:#aab4d8}
        .sb .ni .ni-ic{color:#7e88b3}
        .sb .ni:hover{background:#2c3454!important;color:#e3e8fb!important}
        .sb .ni.active{background:#32406e!important;color:#e7ecff!important}
        .sb .ni.active::before{background:#7c9dff}
        .sb .ni.active .ni-ic{color:#9db4ff!important}
        .sb .nbadge{background:#e2718a}
        .sb .nbadge.y{background:#e0b366;color:#3a2a06}
        .sb .nbadge.wa{background:#5fd19a;color:#083a22}
        .sb .grp-hd{color:#aab4d8}
        .sb .grp-hd .ni-ic{color:#7e88b3}
        .sb .grp-hd .chev{color:#6b76a2}
        .sb .grp-hd:hover{background:#2c3454;color:#e3e8fb}
        .sb .grp.has-active>.grp-hd{color:#e7ecff}
        .sb .grp.has-active>.grp-hd .ni-ic{color:#9db4ff}
        .sb .grp .sub{border-left-color:#333c5e}
        .sb .u-av{box-shadow:0 0 0 2px #242b45}

        /* ── Sidebar collapse + hover-to-reveal tooltip ── */
        .sb{transition:width .2s ease}
        .sb.collapsed{width:64px!important}
        :root{--sb-w:224px}
        .sb.collapsed+.main{margin-left:64px!important}
        .sb.collapsed .sidebar-text-hide,.sb.collapsed .nl,.sb.collapsed .u-nm,.sb.collapsed .u-rl,.sb.collapsed .nbadge{display:none!important}
        .sb.collapsed .grp .sub{display:none!important}
        .sb.collapsed .grp-hd{justify-content:center;font-size:0}
        .sb.collapsed .ni{justify-content:center;gap:0!important;font-size:0}
        .sb .ns.mb-md{margin-bottom:2px!important}
        .sb .ns > .ni, .sb .grp-hd{padding:8px 9px;gap:10px}
        .sb .ns > .ni .ni-ic, .sb .grp-hd .ni-ic{width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;flex:0 0 20px;font-size:18px;line-height:1}
        .sb.collapsed .ni-ic{margin:0}
        .sb.collapsed .u-card{justify-content:center}
        .sb.collapsed .sb-top-row{justify-content:center}
        .sb-collapse-btn{
            position:absolute;top:64px;right:-14px;z-index:210;
            width:28px;height:28px;border-radius:50%;
            background:var(--ac);border:3px solid var(--bg);
            color:#fff;display:flex;align-items:center;justify-content:center;
            cursor:pointer;box-shadow:0 3px 10px rgba(15,23,42,.28);
            transition:background .15s;
        }
        .sb-collapse-btn:hover{background:var(--ac2)}
        .sb-collapse-btn .mi{font-size:15px;transition:transform .2s}
        .sb.collapsed .sb-collapse-btn .mi{transform:rotate(180deg)}
        .sb-tooltip{position:fixed;display:none;background:#1b2138;color:#eef1fb;font-size:11.5px;font-weight:600;padding:6px 10px;border-radius:7px;white-space:nowrap;box-shadow:var(--sh2);z-index:600;pointer-events:none}
        .sb-tooltip.show{display:block}
        .sb-nav{scrollbar-width:thin;scrollbar-color:transparent transparent}
        .sb-nav:hover{scrollbar-color:rgba(255,255,255,.18) transparent}
        .sb-nav::-webkit-scrollbar{width:6px}
        .sb-nav::-webkit-scrollbar-track{background:transparent}
        .sb-nav::-webkit-scrollbar-thumb{background:transparent;border-radius:3px}
        .sb-nav:hover::-webkit-scrollbar-thumb{background:rgba(255,255,255,.18)}
        .sb-nav::-webkit-scrollbar-thumb:hover{background:rgba(255,255,255,.3)}

        /* ── Pill-style search bar (topbar + table search boxes) ── */
        .srch-pill{display:flex;align-items:center;gap:8px;background:#eef1fb;border:1px solid #dde3f5;border-radius:999px;padding:8px 15px;transition:all .18s}
        .srch-pill:focus-within{border-color:var(--ac);background:#fff;box-shadow:0 0 0 3px rgba(61,111,240,.08)}
        .srch-pill .mi{color:#3f4a6b;font-size:19px;flex-shrink:0}
        .srch-pill input{background:transparent!important;border:none!important;outline:none!important;box-shadow:none!important;padding:0!important;margin:0;border-radius:0!important;font-size:13px;line-height:1.3;color:var(--tx);width:100%;font-family:var(--fb)}
        .srch-pill input:focus{box-shadow:none!important;border:none!important}
        .srch-pill input::placeholder{color:#8a93ad}
        .faq-item{border-bottom:1px solid var(--br)}
        .faq-item:last-child{border-bottom:none}
        .faq-q{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 2px;cursor:pointer;font-size:12.5px;font-weight:600;color:var(--tx);background:none;border:none;width:100%;text-align:left;font-family:var(--fb)}
        .faq-q .mi{color:var(--tx3);transition:transform .2s;flex-shrink:0}
        .faq-item.open .faq-q .mi{transform:rotate(180deg)}
        .faq-a{max-height:0;overflow:hidden;transition:max-height .2s ease}
        .faq-item.open .faq-a{max-height:200px}
        .faq-a p{font-size:12px;color:var(--tx2);line-height:1.55;padding:0 2px 13px}
        .tb-av-btn{padding:4px 10px 4px 4px;border-radius:999px;transition:background .15s}
        .tb-av-btn:hover,.tb-av-btn.active{background:var(--sf2)}

        /* ── Dashboard greeting header ── */
        .greet-hdr{display:flex;align-items:center;justify-content:space-between;background:linear-gradient(135deg,#eef3ff,#f5f0ff);border:1px solid #dfe6fb;border-radius:16px;padding:16px 22px}
        .greet-hdr h1{font-size:19px;font-weight:800;color:var(--tx);margin-bottom:3px}
        .greet-hdr p{font-size:12px;color:var(--tx3)}
        .greet-hdr .gt-box{text-align:right;flex-shrink:0}
        .greet-hdr .gt-lbl{font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.06em;font-weight:700}
        .greet-hdr .gt-val{font-size:21px;font-weight:800;color:var(--em);font-family:var(--fd)}
        /* Structural helpers still needed by JS / page layout */
        .sb{width:var(--sb-w)!important} /* one width for sidebar + content offset */
        .main{margin-left:var(--sb-w)!important;min-height:100vh;display:flex;flex-direction:column;transition:margin-left .2s ease}
        .content{padding:20px 24px;flex:1}
        .transition-soft{transition:all 0.2s cubic-bezier(0.4,0,0.2,1)}

        .btn{display:inline-flex;align-items:center;gap:5px;padding:7px 13px;border-radius:var(--r2);font-size:12px;font-weight:600;cursor:pointer;border:none;transition:all .18s;font-family:var(--fb)}
        .bp{background:var(--ac);color:#fff;box-shadow:0 2px 6px rgba(61,111,240,.3)}.bp:hover{background:var(--ac2);transform:translateY(-1px)}
        .bg{background:var(--sf);color:var(--tx2);border:1px solid var(--br)}.bg:hover{background:var(--sf2);color:var(--tx)}
        .bd{background:var(--ro);color:#fff}.bd:hover{background:#b91c1c}
        .bwa{background:#25d366;color:#fff}.bwa:hover{background:#128c7e}
        .bor{background:var(--or);color:#fff}.bor:hover{background:#c2410c}

        .content{padding:20px 24px;flex:1}
        .page{display:none}.page.active{display:block}

        /* stats-grid — used on fees/attendance/books/reports pages (dashboard uses Tailwind grid-cols-4) */
        .stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px}
        .sc{background:var(--sf);border:0.5px solid var(--br);border-radius:var(--r);padding:12px 14px;position:relative;overflow:hidden;transition:all .22s;box-shadow:var(--sh)}
        .sc:hover{transform:translateY(-2px);box-shadow:var(--sh2)}
        .s-row{display:flex;align-items:center;gap:9px;margin-bottom:6px}
        .s-ic{width:32px;height:32px;min-width:32px;border-radius:8px;display:flex;align-items:center;justify-content:center}
        .s-lb{font-size:10px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;line-height:1.2}
        .s-vl{font-size:22px;font-weight:700;color:var(--tx);line-height:1;margin-bottom:3px;font-family:var(--fd)}
        .s-mt{font-size:10px;color:var(--tx3)}
        .bup{background:rgba(22,163,74,.12);color:var(--em);font-size:10px;font-weight:600;padding:2px 6px;border-radius:5px}
        .bdn{background:rgba(220,38,38,.10);color:var(--ro);font-size:10px;font-weight:600;padding:2px 6px;border-radius:5px}

        .panel{background:var(--sf);border:1px solid var(--br);border-radius:var(--r);overflow:hidden;margin-bottom:16px;box-shadow:var(--sh)}
        .ph{padding:14px 18px;border-bottom:1px solid var(--br);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
        .pt{font-family:var(--fd);font-size:15px;color:var(--tx)}.pb{padding:16px}

        .tw{overflow-x:auto}
        table{width:100%;border-collapse:collapse;font-size:12px}
        thead th{text-align:left;padding:9px 13px;background:var(--sf2);color:var(--tx3);font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:.9px;font-family:var(--fm);border-bottom:1px solid var(--br)}
        tbody tr{border-bottom:1px solid var(--br);transition:background .13s}
        tbody tr:hover{background:#f5f7ff}
        tbody tr:last-child{border-bottom:none}
        tbody td{padding:10px 13px;color:var(--tx2);vertical-align:middle}

        .tag{display:inline-flex;align-items:center;gap:3px;padding:3px 8px;border-radius:5px;font-size:10px;font-weight:600;font-family:var(--fm)}
        .tpd{background:var(--c-green);color:#166534;border:1px solid var(--cg)}
        .tpn{background:var(--c-amber);color:#92400e;border:1px solid var(--ca2)}
        .tod{background:var(--c-rose);color:#9f1239;border:1px solid var(--cr)}
        .tac{background:var(--c-blue);color:#1e40af;border:1px solid var(--cb)}
        .tis{background:var(--c-purple);color:#5b21b6;border:1px solid var(--cp)}
        .trt{background:var(--c-teal);color:#0f766e;border:1px solid var(--ct)}
        .tav{background:var(--c-sky);color:#075985;border:1px solid var(--cs)}
        .twa{background:var(--c-green);color:#166534;border:1px solid var(--cg)}
        .tpart{background:var(--c-sky);color:#075985;border:1px solid var(--cs)}
        .tor{background:var(--c-orange);color:#9a3412;border:1px solid var(--co)}

        /* ── REPORT CARDS ── */
        .rpt-card{background:var(--sf);border:1px solid var(--br);border-top:3px solid var(--rc,var(--ac));border-radius:var(--r);padding:18px 16px;cursor:pointer;transition:all .2s;box-shadow:var(--sh);display:flex;flex-direction:column;align-items:center;text-align:center;gap:8px}
        .rpt-card:hover{transform:translateY(-3px);box-shadow:var(--sh2)}
        .rpt-ic{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;margin-bottom:2px}
        .rpt-lb{font-weight:700;font-size:13px;color:var(--tx)}
        .rpt-ds{font-size:10.5px;color:var(--tx3)}

        .mo{display:none;position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:500;align-items:center;justify-content:center;padding:16px;backdrop-filter:blur(4px)}
        .mo.open{display:flex}
        .md{background:var(--sf);border-radius:var(--r);width:100%;max-width:540px;max-height:94vh;overflow:hidden;display:flex;flex-direction:column;box-shadow:var(--sh2);animation:mIn .22s ease;border:1px solid var(--br)}
        .md.wide{max-width:680px}.md.lg{max-width:800px}
        @keyframes mIn{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
        .mh{padding:16px 20px;border-bottom:1px solid var(--br);display:flex;align-items:center;justify-content:space-between;background:var(--sf2);flex-shrink:0}
        .mt{font-family:var(--fd);font-size:16px;color:var(--tx)}
        .mc{width:30px;height:30px;border-radius:8px;background:var(--sf);border:1px solid var(--br);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--tx3);transition:all .18s}
        .mc:hover{background:var(--c-rose);color:var(--ro);border-color:var(--cr)}
        .mb{padding:20px;overflow-y:auto;flex:1;min-height:0}.mf{padding:13px 20px;border-top:1px solid var(--br);display:flex;justify-content:flex-end;gap:9px;background:var(--sf2);flex-shrink:0}

        .fg{display:grid;grid-template-columns:1fr 1fr;gap:13px}
        .fgi{display:flex;flex-direction:column;gap:5px}.fgi.full{grid-column:1/-1}
        label{font-size:11px;font-weight:600;color:var(--tx2);letter-spacing:.3px}
        input,select,textarea{padding:8px 11px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf);color:var(--tx);font-size:12.5px;font-family:var(--fb);outline:none;transition:all .18s;width:100%}
        input:focus,select:focus,textarea:focus{border-color:var(--ac);box-shadow:0 0 0 3px rgba(61,111,240,.1);background:#fff}
        textarea{resize:vertical;min-height:70px}select option{background:var(--sf)}
        .sdiv{font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:1.2px;font-family:var(--fm);padding:8px 0 5px;border-bottom:1px solid var(--br);margin-bottom:10px}

        .sec-hd{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;gap:8px}
        .sec-t{font-family:var(--fd);font-size:16px;color:var(--tx)}.sec-s{font-size:11px;color:var(--tx3);margin-top:2px}

        .sbar{height:10px;background:var(--sf2);border-radius:20px;overflow:hidden;margin-bottom:5px;border:1px solid var(--br)}
        .sfill{height:100%;border-radius:20px;transition:width 1s ease}
        .sf-g{background:linear-gradient(90deg,var(--em),#4ade80)}.sf-y{background:linear-gradient(90deg,var(--gd),var(--gd2))}.sf-r{background:linear-gradient(90deg,var(--ro),#f87171)}
        .bst{font-size:9px;font-weight:700;padding:3px 8px;border-radius:20px;font-family:var(--fm)}
        .bst-o{background:var(--c-green);color:#166534}.bst-f{background:var(--c-rose);color:#9f1239}.bst-n{background:var(--c-amber);color:#92400e}

        .seat-visual{display:flex;flex-wrap:wrap;gap:6px;margin-top:0}
        .seat-cell{width:58px;height:56px;border-radius:11px;border:2px solid;display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:pointer;transition:all .15s cubic-bezier(.4,0,.2,1);font-weight:700;position:relative;gap:2px}
        .seat-cell:hover{transform:translateY(-2px);z-index:5;box-shadow:0 4px 14px rgba(0,0,0,.13)}
        .seat-cell.seat-selected{outline:2.5px solid var(--ac);outline-offset:2px;transform:translateY(-2px);z-index:10}
        /* Muted status colours */
        .seat-vac    {background:#f1f4f9;border-color:#c8d0de;color:#64748b}
        .seat-occ    {background:#eef2ff;border-color:#a5b4fc;color:#3730a3}
        .seat-due    {background:#fefce8;border-color:#fde047;color:#854d0e;animation:seatPulse 2s infinite}
        .seat-overdue{background:#fff1f2;border-color:#fda4af;color:#9f1239;animation:seatPulse 1s infinite}
        @keyframes seatPulse{0%,100%{opacity:1}50%{opacity:.5}}
        .seat-num{font-size:13px;font-family:var(--fm);font-weight:700;line-height:1}
        .seat-init{font-size:11px;font-weight:800;line-height:1;opacity:.85}
        .seat-status-ic{font-size:13px;line-height:1;opacity:.7}
        .seat-num{font-size:11px;font-family:var(--fm);font-weight:700;line-height:1;letter-spacing:.02em}
        .seat-init{font-size:11px;font-weight:700;line-height:1}
        .seat-occ{background:#dbeafe;border-color:#93c5fd;color:#1d4ed8}
        .seat-vac{background:var(--c-green);border-color:var(--cg);color:#166534}
        .seat-due{background:var(--c-amber);border-color:var(--ca2);color:#92400e;animation:pulseDue 2s infinite}
        .seat-overdue{background:var(--c-rose);border-color:var(--cr);color:#9f1239;animation:pulseDue 1s infinite;box-shadow:0 0 0 4px rgba(220,38,38,.18)}
        .seat-tooltip{display:none;position:absolute;bottom:calc(100%+8px);left:50%;transform:translateX(-50%);background:var(--tx);color:#fff;font-size:10px;padding:6px 12px;border-radius:8px;white-space:nowrap;z-index:20;pointer-events:none;line-height:1.5;text-align:center;box-shadow:0 4px 12px rgba(0,0,0,.18)}
        .seat-cell:hover .seat-tooltip{display:block}
        .seat-multishift-dot{position:absolute;top:4px;right:4px;width:7px;height:7px;border-radius:50%;background:#f97316;border:1.5px solid #fff;box-shadow:0 0 0 1.5px rgba(249,115,22,.3)}
        .shift-tab{display:flex;align-items:center;gap:8px;padding:9px 16px;border-radius:9px;border:none;background:transparent;cursor:pointer;transition:all .15s;font-size:12.5px;font-weight:600;color:var(--tx2);flex:1;justify-content:center;white-space:nowrap}
        .shift-tab:hover{background:var(--sf2);color:var(--tx)}
        .shift-tab.active{background:var(--ac);color:#fff;box-shadow:0 2px 8px rgba(61,111,240,.3)}
        .shift-tab .mi{font-size:17px}
        .shift-tab-badge{font-size:9.5px;font-weight:700;padding:1px 7px;border-radius:20px;font-family:var(--fm)}
        .shift-tab:not(.active) .shift-tab-badge{background:var(--sf3);color:var(--tx3)}
        .shift-tab.active .shift-tab-badge{background:rgba(255,255,255,.25);color:#fff}
        .seat-summary{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:14px;border-top:1px solid var(--br)}
        /* Batch tab pills */
        /* (old .batch-tab styles removed — replaced by .shift-tab) */
        .ss-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 13px 6px 9px;border-radius:20px;border:1.5px solid;font-family:var(--fm);box-shadow:0 1px 4px rgba(0,0,0,.07);transition:transform .15s;cursor:default}
        .ss-chip:hover{transform:translateY(-1px)}
        .ss-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
        .ss-ic{font-family:'Material Symbols Outlined';font-style:normal;font-size:14px;line-height:1;display:inline-flex;align-items:center;font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24}
        .ss-cnt{font-size:13px;font-weight:800}
        .ss-lbl{font-size:10px;font-weight:600}
        .ss-vac{background:var(--c-green);border-color:var(--cg);color:#15803d}
        .ss-vac .ss-dot{background:#16a34a;box-shadow:0 0 0 2px rgba(22,163,74,.2)}
        .ss-occ{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8}
        .ss-occ .ss-dot{background:#3b82f6;box-shadow:0 0 0 2px rgba(59,130,246,.2)}
        .ss-due{background:var(--c-amber);border-color:var(--ca2);color:#92400e}
        .ss-due .ss-dot{background:#d97706;box-shadow:0 0 0 2px rgba(217,119,6,.2)}
        .ss-od{background:var(--c-rose);border-color:var(--cr);color:#9f1239}
        .ss-od .ss-dot{background:#e11d48;box-shadow:0 0 0 2px rgba(225,29,72,.2);animation:pulseDue 1s infinite}
        @keyframes pulseDue{0%,100%{opacity:1}50%{opacity:.55}}

        /* ── SEAT LEGEND ── */
        .seat-legend{display:flex;flex-wrap:wrap;gap:8px;padding:10px 14px;background:var(--sf2);border-top:1px solid var(--br)}
        .sl-item{display:flex;align-items:center;gap:7px;font-size:11px;font-weight:500;color:var(--tx2)}
        .sl-dot{width:22px;height:14px;border-radius:4px;border:1px solid;flex-shrink:0}
        /* Sticky table header inside scrollable container */
        .tw table thead th{position:sticky;top:0;z-index:2;background:var(--sf2)}

        .dn-wrap{display:flex;align-items:center;gap:18px;padding:16px 18px}
        .dn-leg{flex:1;display:flex;flex-direction:column;gap:7px}
        .dli{display:flex;align-items:center;gap:7px;font-size:12px}
        .dld{width:8px;height:8px;border-radius:3px}.dll{flex:1;color:var(--tx2)}.dlv{font-weight:700;font-family:var(--fm);font-size:12px}

        .act-it{display:flex;gap:10px;padding:10px 0;border-bottom:1px solid var(--br)}
        .act-it:last-child{border-bottom:none}
        .act-d{width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:13px;flex-shrink:0}
        .act-tx{font-size:12px;color:var(--tx2);line-height:1.5}.act-tx strong{color:var(--tx)}.act-tm{font-size:10px;color:var(--tx3);font-family:var(--fm);margin-top:2px}

        .cbar{flex:1;border-radius:4px 4px 0 0;cursor:pointer;position:relative}
        .cbar:hover{opacity:.75}
        .cbar .tt{display:none;position:absolute;bottom:calc(100%+4px);left:50%;transform:translateX(-50%);background:var(--tx);color:#fff;font-size:9px;padding:2px 7px;border-radius:4px;white-space:nowrap;font-family:var(--fm);z-index:10}
        .cbar:hover .tt{display:block}

        .mcal{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;font-family:var(--fm);margin-top:4px}
        .cal-dl{text-align:center;color:var(--tx3);padding:4px 0;font-size:10px;font-weight:700;letter-spacing:.3px}
        .cal-d{text-align:center;padding:7px 2px;border-radius:8px;cursor:pointer;color:var(--tx2);transition:all .15s;font-size:12px;font-weight:600;line-height:1;position:relative}
        .cal-d:hover{background:var(--sf2);color:var(--ac)}
        .cal-d.today{background:var(--ac);color:#fff;font-weight:800;box-shadow:0 2px 8px rgba(61,111,240,.3)}
        .cal-d.event{color:var(--tx2);font-weight:700}
        .cal-d.empty{color:transparent;pointer-events:none}

        .toast-wrap{position:fixed;bottom:18px;right:18px;z-index:9999;display:flex;flex-direction:column;gap:7px}
        .toast{padding:12px 16px;border-radius:var(--r2);background:var(--tx);color:#fff;font-size:12.5px;font-weight:500;box-shadow:var(--sh2);display:flex;align-items:center;gap:8px;animation:tIn .28s ease;min-width:230px}
        .toast.ok{background:var(--em)}.toast.er{background:var(--ro)}.toast.wn{background:var(--gd)}.toast.wa{background:var(--wa)}
        @keyframes tIn{from{opacity:0;transform:translateX(28px)}to{opacity:1;transform:translateX(0)}}
        @keyframes tOut{from{opacity:1}to{opacity:0;transform:translateX(28px)}}

        .tabs{display:flex;gap:2px;background:var(--sf2);padding:4px;border-radius:var(--r2);border:1px solid var(--br)}
        .tab{flex:1;padding:6px 10px;text-align:center;font-size:11.5px;font-weight:500;color:var(--tx3);border-radius:7px;cursor:pointer;transition:all .18s;white-space:nowrap}
        .tab.active{background:var(--sf);color:var(--tx);font-weight:600;box-shadow:var(--sh)}

        .pag{display:flex;align-items:center;justify-content:space-between;padding:10px 14px;border-top:1px solid var(--br);gap:8px}
        .pag-i{font-size:11px;color:var(--tx3);white-space:nowrap;flex-shrink:0}.pag-b{display:flex;gap:3px;flex:1;justify-content:center}
        .pb2{padding:3px 9px;border-radius:8px;font-size:11px;font-weight:600;cursor:pointer;border:1px solid var(--br);background:var(--sf);color:var(--tx2);transition:all .18s;font-family:var(--fb)}
        .pb2:hover{background:var(--sf2);color:var(--tx)}
        .pb2.active{background:var(--ac);color:#fff;border-color:var(--ac);box-shadow:0 2px 6px rgba(61,111,240,.3)}
        .pg-nav{width:26px;height:26px;border-radius:8px;border:1px solid var(--br);background:var(--sf);color:var(--tx2);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:all .18s;flex-shrink:0}
        .pg-nav:hover:not(:disabled){background:var(--sf2);color:var(--tx)}
        .pg-nav:disabled{opacity:.4;cursor:not-allowed}
        .pg-dots{width:22px;text-align:center;color:var(--tx3);font-size:11px;flex-shrink:0}

        /* ── Row action dropdown menu (icon + text, portal-based so it escapes table scroll) ── */
        .act-btn{width:28px;height:28px;border-radius:8px;border:1px solid var(--br);background:var(--sf);color:var(--tx3);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:all .15s}
        .act-btn:hover,.act-btn.active{background:var(--sf2);color:var(--tx);border-color:var(--br2)}
        .act-btn.active{background:var(--ac);color:#fff;border-color:var(--ac)}
        .act-menu{position:fixed;display:none;flex-direction:column;gap:1px;min-width:190px;background:var(--sf);border:1px solid var(--br);border-radius:12px;box-shadow:var(--sh2);padding:5px;z-index:500}
        .act-menu.open{display:flex}
        .act-item{display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:8px;border:none;background:none;font-size:12px;font-weight:500;color:var(--tx2);cursor:pointer;text-align:left;width:100%;font-family:var(--fb);transition:all .12s}
        .act-item:hover{background:var(--sf3);color:var(--tx)}
        .act-item .mi{font-size:16px;color:var(--tx3);flex-shrink:0}
        .act-item:hover .mi{color:var(--ac)}
        .act-item.danger{color:var(--ro)}
        .act-item.danger:hover{background:var(--c-rose);color:var(--ro)}
        .act-item.danger .mi{color:var(--ro)}
        .act-item:disabled{opacity:.4;cursor:not-allowed;pointer-events:none}
        .act-sep{height:1px;background:var(--br);margin:4px 3px}

        .prg{height:6px;background:var(--sf2);border-radius:3px;overflow:hidden;border:1px solid var(--br)}
        .prf{height:100%;border-radius:3px}

        .g2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        .g3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
        .g4{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
        .gm{display:grid;grid-template-columns:1fr 320px;gap:16px}

        .empty{text-align:center;padding:12px 16px;color:var(--tx3)}
        .empty .ei{font-size:38px;margin-bottom:8px}.empty .et{font-size:12.5px}

        /* stats-grid, qa-gr, al-row, al-card → now Tailwind on dashboard */

        .fi{display:flex;align-items:center;gap:10px;padding:10px 13px;background:var(--sf2);border-radius:var(--r2);margin-bottom:7px;border:1px solid var(--br)}
        .fd2{width:8px;height:8px;border-radius:50%;flex-shrink:0}.fn2{flex:1;font-size:12.5px;font-weight:500}.fsb{font-size:10px;color:var(--tx3)}.fa{font-size:13px;font-weight:700;font-family:var(--fm)}

        .ei2{display:flex;align-items:center;gap:11px;padding:11px 13px;background:var(--sf);border:1px solid var(--br);border-radius:var(--r2);box-shadow:var(--sh)}
        .eic{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0}
        .en2{font-size:12.5px;font-weight:600;color:var(--tx)}.ed{font-size:10px;color:var(--tx3);font-family:var(--fm)}.ea{font-size:13px;font-weight:700;font-family:var(--fm)}.ea-d{color:var(--ro)}.ea-c{color:var(--em)}

        .si{display:flex;align-items:center;gap:8px}
        .sav{width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff;flex-shrink:0}

        /* chip, nb-btn, nd — now Tailwind inline in topbar */

        .fee-bal-badge{display:inline-flex;align-items:center;padding:2px 7px;background:var(--c-rose);color:#9f1239;border:1px solid var(--cr);border-radius:5px;font-size:10px;font-weight:700;font-family:var(--fm)}
        .fee-partial-wrap{margin-top:4px}.fee-partial-bar{height:4px;background:var(--sf2);border-radius:2px;overflow:hidden;margin-bottom:2px;border:1px solid var(--br)}
        .fee-partial-fill{height:100%;background:linear-gradient(90deg,var(--ac),#60a5fa);border-radius:2px}
        .fee-due-row{background:rgba(220,38,38,.02)}.fee-partial-row{background:rgba(217,119,6,.02)}

        .perm-row{display:flex;align-items:center;justify-content:space-between;padding:9px 13px;border:1px solid var(--br);border-radius:var(--r2);margin-bottom:7px;background:var(--sf2)}
        .perm-card-lbl:hover{border-color:rgba(61,111,240,.4)!important;box-shadow:0 2px 8px rgba(61,111,240,.08)}
        .toggle-wrap{position:relative;display:inline-block;width:36px;height:20px}
        .toggle-inp{opacity:0;width:0;height:0;position:absolute}
        .toggle-sl{position:absolute;inset:0;background:var(--br2);border-radius:20px;cursor:pointer;transition:.2s}
        .toggle-sl::before{content:'';position:absolute;width:14px;height:14px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.2s}
        .toggle-inp:checked+.toggle-sl{background:var(--ac)}
        .toggle-inp:checked+.toggle-sl::before{transform:translateX(16px)}

        .sp-header{background:linear-gradient(135deg,var(--ac),var(--vi));border-radius:var(--r) var(--r) 0 0;padding:22px 22px 54px;position:relative;flex-shrink:0}
        .sp-header::before{content:'';position:absolute;top:-30px;right:-30px;width:150px;height:150px;border-radius:50%;background:rgba(255,255,255,.08);pointer-events:none}
        .sp-av-wrap{position:absolute;bottom:-34px;left:22px;z-index:2}
        .sp-av{width:68px;height:68px;border-radius:18px;border:3px solid var(--sf);display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;color:#fff;box-shadow:var(--sh2)}
        .sp-name{color:#fff;font-family:var(--fd);font-size:20px;margin-bottom:3px}
        .sp-id{color:rgba(255,255,255,.75);font-size:11px;font-family:var(--fm)}
        .sp-body{padding:46px 22px 14px;overflow-y:auto;flex:1;min-height:0}
        .sp-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px}
        .sp-field{display:flex;flex-direction:column;gap:3px}.sp-field.full{grid-column:1/-1}
        .sp-label{font-size:10px;font-weight:600;color:var(--tx3);text-transform:uppercase;letter-spacing:.6px;font-family:var(--fm)}
        .sp-val{font-size:13px;font-weight:500;color:var(--tx);padding:7px 11px;background:var(--sf2);border-radius:var(--r2);border:1px solid var(--br);transition:all .18s}
        .sp-val.editable{cursor:text}.sp-val.editable:hover{border-color:var(--br2)}
        .sp-val.editable:focus{border-color:var(--ac);outline:none;background:#fff;box-shadow:0 0 0 3px rgba(61,111,240,.1)}
        .sp-section{font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:1px;font-family:var(--fm);margin:14px 0 8px;padding-bottom:5px;border-bottom:1px solid var(--br)}
        .sp-fee-bar{height:8px;background:var(--sf2);border-radius:4px;overflow:hidden;margin:5px 0;border:1px solid var(--br)}
        .sp-fee-fill{height:100%;border-radius:4px;background:linear-gradient(90deg,var(--em),#4ade80)}
        .sp-stat{display:flex;align-items:center;gap:8px;padding:10px 13px;background:var(--sf2);border-radius:var(--r2);font-size:12px;border:1px solid var(--br)}
        .sp-stat-ic{font-size:17px}
        .sp-edit-toggle{display:flex;align-items:center;gap:6px;padding:4px 10px;border-radius:20px;border:1px solid var(--br);background:var(--sf);color:var(--tx2);font-size:11px;font-weight:600;cursor:pointer;transition:all .18s}
        .sp-edit-toggle:hover,.sp-edit-toggle.on{background:var(--ac);color:#fff;border-color:var(--ac)}
        .sp-seat-chip{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;background:var(--c-blue);border:1px solid var(--cb);border-radius:20px;font-size:12px;font-weight:700;color:var(--ac);font-family:var(--fm);cursor:pointer;transition:all .18s}
        .sp-seat-chip:hover{background:rgba(61,111,240,.15);transform:scale(1.04)}
        /* ── NEW profile improvements ── */
        .sp-left-banner{display:none;align-items:center;gap:10px;padding:10px 14px;background:rgba(220,38,38,.08);border:1px solid rgba(220,38,38,.2);border-radius:var(--r2);margin-bottom:12px;font-size:12px;color:#9f1239}
        .sp-left-banner.show{display:flex}
        .sp-balance-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 13px;border-radius:30px;font-size:13px;font-weight:700;border:1.5px solid}
        .sp-balance-pill.due{background:rgba(239,68,68,.08);color:#dc2626;border-color:rgba(239,68,68,.25)}
        .sp-balance-pill.clear{background:rgba(16,185,129,.08);color:#059669;border-color:rgba(16,185,129,.25)}
        .sp-phone-link{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:500;color:var(--tx);text-decoration:none}
        .sp-phone-link:hover{color:var(--ac)}
        .sp-hist-row{display:grid;grid-template-columns:auto 1fr auto auto;gap:8px;align-items:center;padding:8px 11px;border-radius:var(--r2);background:var(--sf2);border:1px solid var(--br);margin-bottom:6px;font-size:12px}
        .sp-hist-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
        .sp-actions-primary{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px}
        .sp-actions-secondary{display:flex;gap:6px;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--br)}

        /* ── WHATSAPP TEMPLATE GRID ── */
        .wa-tpl{
            background:#fafcff;
            border:1.5px solid #dde5f7;
            border-radius:var(--r);
            padding:14px 12px;
            cursor:pointer;
            transition:all .18s;
            text-align:center;
            display:flex;flex-direction:column;align-items:center;gap:5px;
            box-shadow:0 1px 3px rgba(61,111,240,.06);
        }
        .wa-tpl:hover{border-color:var(--ac);background:#eff4ff;box-shadow:0 4px 14px rgba(61,111,240,.12);transform:translateY(-2px);}
        .wa-tpl.selected{border-color:var(--ac);background:#eff4ff;box-shadow:0 0 0 2px rgba(61,111,240,.18);}
        .wt-ic{font-size:22px;line-height:1;margin-bottom:2px;}
        .wt-lb{font-size:11.5px;font-weight:700;color:var(--tx);line-height:1.3;}
        .wt-ds{font-size:9.5px;color:var(--tx3);line-height:1.3;font-family:var(--fm);}

        /* ── WHATSAPP PAGE SECTIONS ── */
        .wa-section{background:#fff;border:1.5px solid #e0e8f5;border-radius:var(--r);overflow:hidden;margin-bottom:14px;box-shadow:0 1px 4px rgba(61,111,240,.05);}
        .wa-section-hd{padding:12px 18px;border-bottom:1.5px solid #e8eef8;background:#f5f8ff;display:flex;align-items:center;justify-content:space-between;}
        .wa-section-hd .pt{font-family:var(--fd);font-size:14px;color:var(--tx);}
        .wa-compose-row{display:flex;flex-direction:column;gap:8px;padding:16px;}
        .wa-compose-field{display:flex;flex-direction:column;gap:5px;}
        .wa-compose-field label{font-size:11px;font-weight:600;color:var(--tx2);letter-spacing:.3px;}
        .wa-preview-box{background:#e5ddd5;border-radius:12px;padding:16px;min-height:200px;}
        .wa-preview-contact{display:flex;align-items:center;gap:8px;margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid rgba(0,0,0,.1);}
        .wa-bulk-card{background:#fafcff;border:1.5px solid #dde5f7;border-radius:var(--r2);padding:14px;text-align:center;}
        .wa-bulk-card:hover{border-color:var(--ac);background:#eff4ff;}

        /* ── WA QR BOX ── */
        .wa-qr-box{display:flex;flex-direction:column;align-items:center;gap:12px;padding:18px;background:rgba(37,211,102,.04);border:1px solid rgba(37,211,102,.2);border-radius:var(--r);cursor:pointer;transition:all .2s}
        .wa-qr-box:hover{background:rgba(37,211,102,.08)}
        .wa-qr-img{width:160px;height:160px;border:2px solid var(--wa);border-radius:10px;display:flex;align-items:center;justify-content:center;background:#fff;overflow:hidden}
        .wa-conn-badge{display:flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;font-size:10px;font-weight:700;font-family:var(--fm)}
        .wa-conn-ok{background:rgba(37,211,102,.12);color:var(--wa2);border:1px solid rgba(37,211,102,.25)}
        .wa-conn-no{background:var(--c-rose);color:var(--ro);border:1px solid var(--cr)}
        .wa-steps{display:flex;flex-direction:column;gap:8px}
        .wa-step{display:flex;align-items:flex-start;gap:10px;font-size:12px;color:var(--tx2)}
        .wa-step-n{width:22px;height:22px;border-radius:50%;background:var(--wa);color:#fff;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        @keyframes waPulse{0%,100%{opacity:1}50%{opacity:.4}}

        @keyframes fuUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
        .page.active>*{animation:fuUp .25s ease both}

        ::-webkit-scrollbar{width:5px;height:5px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background:var(--br2);border-radius:3px}

        /* ── LOGOUT TOAST ── */
        .logout-toast{
            position:fixed;bottom:22px;right:22px;z-index:10000;
            background:#fff;border:1px solid var(--br);border-radius:14px;
            box-shadow:0 8px 32px rgba(15,23,42,.16),0 2px 8px rgba(15,23,42,.08);
            padding:16px 18px;min-width:280px;max-width:320px;
            display:flex;flex-direction:column;gap:12px;
            animation:ltIn .32s cubic-bezier(.22,1,.36,1) both;
            border-left:3px solid var(--ro);
        }
        .logout-toast.closing{animation:ltOut .26s ease forwards}
        .lt-top{display:flex;align-items:center;gap:10px}
        .lt-icon{width:36px;height:36px;border-radius:10px;background:rgba(220,38,38,.10);display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .lt-title{font-size:13.5px;font-weight:700;color:var(--tx)}
        .lt-sub{font-size:11.5px;color:var(--tx3);margin-top:1px}
        .lt-meta{font-size:10.5px;color:var(--tx3);background:var(--sf2);border-radius:7px;padding:6px 10px;display:flex;align-items:center;gap:6px;font-family:var(--fm)}
        .lt-actions{display:flex;gap:8px}
        .lt-cancel{flex:1;padding:8px 0;border-radius:8px;border:1px solid var(--br);background:var(--sf2);color:var(--tx2);font-size:12px;font-weight:600;cursor:pointer;font-family:var(--fb);transition:all .15s}
        .lt-cancel:hover{background:var(--sf);border-color:var(--br2)}
        .lt-confirm{flex:1.4;padding:8px 0;border-radius:8px;border:none;background:var(--ro);color:#fff;font-size:12px;font-weight:700;cursor:pointer;font-family:var(--fb);display:flex;align-items:center;justify-content:center;gap:5px;transition:all .15s;box-shadow:0 2px 8px rgba(220,38,38,.28)}
        .lt-confirm:hover{background:#b91c1c;transform:translateY(-1px)}
        @keyframes ltIn{from{opacity:0;transform:translateX(60px) scale(.97)}to{opacity:1;transform:translateX(0) scale(1)}}
        @keyframes ltOut{from{opacity:1;transform:translateX(0)}to{opacity:0;transform:translateX(60px)}}

        /* ── RENEWAL ────────────────────────────────────────── */
        .ren-card{background:var(--sf);border:1px solid var(--br);border-radius:var(--r);padding:14px 16px;display:flex;align-items:center;gap:12px;transition:all .2s}
        .ren-card:hover{border-color:var(--ac);box-shadow:var(--sh)}
        .ren-av{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#fff;flex-shrink:0}
        .ren-info{flex:1;min-width:0}
        .ren-name{font-size:13px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .ren-meta{font-size:10px;color:var(--tx3);font-family:var(--fm);margin-top:2px}
        .ren-badge{font-size:9px;font-weight:700;padding:2px 7px;border-radius:10px;font-family:var(--fm)}
        .ren-overdue{background:rgba(220,38,38,.1);color:var(--ro)}
        .ren-soon{background:rgba(217,119,6,.1);color:var(--gd)}
        .ren-ok{background:rgba(22,163,74,.1);color:var(--em)}
        /* ── STAFF ATTENDANCE & SALARY ──────────────────────── */
        .sa-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px}
        .sa-card{background:var(--sf);border:1px solid var(--br);border-radius:var(--r);padding:14px;text-align:center;transition:all .2s}
        .sa-card:hover{transform:translateY(-2px);box-shadow:var(--sh)}
        .att-row{display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--br)}
        .att-row:last-child{border-bottom:none}
        .att-av{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;flex-shrink:0}
        .att-name{font-size:13px;font-weight:600;color:var(--tx);flex:1}
        .att-role{font-size:10px;color:var(--tx3);font-family:var(--fm)}
        .att-toggle{display:flex;gap:4px}
        .att-btn{padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;border:none;transition:all .15s}
        .att-p{background:rgba(22,163,74,.12);color:var(--em)}.att-p.active,.att-p:hover{background:var(--em);color:#fff}
        .att-a{background:rgba(220,38,38,.1);color:var(--ro)}.att-a.active,.att-a:hover{background:var(--ro);color:#fff}
        .att-h{background:rgba(217,119,6,.1);color:var(--gd)}.att-h.active,.att-h:hover{background:var(--gd);color:#fff}
        .sal-row{display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--br)}
        .sal-row:last-child{border-bottom:none}
        .sal-days{font-size:11px;color:var(--tx3);font-family:var(--fm)}
        .sal-amt{font-size:14px;font-weight:700;font-family:var(--fm);color:var(--em)}
        /* ── AUDIT LOG ──────────────────────────────────────── */
        /* ── AUDIT LOG ──────────────────────────────────────────────────── */
        #page-audit{}
        .audit-page-hd{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px;gap:12px;flex-wrap:wrap}
        .audit-hd-left{}
        .audit-page-title{font-size:22px;font-weight:800;color:var(--tx);letter-spacing:-.4px;line-height:1.1}
        .audit-page-sub{font-size:12px;color:var(--tx3);margin-top:4px}
        .audit-hd-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
        .audit-btn-export{display:inline-flex;align-items:center;gap:5px;padding:7px 13px;border-radius:var(--r2);font-size:11.5px;font-weight:600;cursor:pointer;border:1px solid var(--br);background:var(--sf);color:var(--tx2);transition:all .15s}
        .audit-btn-export:hover{background:var(--sf2);border-color:var(--br2)}
        .audit-btn-clear{display:inline-flex;align-items:center;gap:5px;padding:7px 13px;border-radius:var(--r2);font-size:11.5px;font-weight:600;cursor:pointer;border:1px solid var(--cr);background:var(--c-rose);color:var(--ro);transition:all .15s}
        .audit-btn-clear:hover{background:#f9d8d5}
        /* Stats row — Option A pill chips */
        .audit-stats-row{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
        .audit-stat-chip{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:500;border:1px solid var(--br);background:var(--sf);color:var(--tx2);cursor:pointer;transition:all .15s;white-space:nowrap}
        .audit-stat-chip:hover{background:var(--sf2);border-color:var(--br2)}
        .audit-stat-chip.asc-on{background:var(--asc-bg,var(--c-blue));color:var(--asc-cl,var(--ac));border-color:var(--asc-cl,var(--ac))}
        .asc-icon{font-size:13px;line-height:1}
        .asc-count{font-size:10px;font-weight:700;padding:0 5px;border-radius:8px;background:rgba(0,0,0,.07);color:inherit}
        .audit-stat-chip.asc-on .asc-count{background:rgba(255,255,255,.25)}
        .asc-label{font-size:12px}
        .asc-right{}
        /* Search bar — single row 3 columns */
        .audit-search-bar{display:grid;grid-template-columns:2fr 1fr 1fr;gap:8px;margin-bottom:12px;align-items:center}
        .audit-srch-wrap{position:relative}
        .audit-srch-wrap input{width:100%;padding:8px 12px 8px 34px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf);color:var(--tx);font-size:12px;outline:none;transition:all .15s}
        .audit-srch-wrap input:focus{border-color:var(--ac);box-shadow:0 0 0 3px rgba(61,111,240,.08)}
        .audit-srch-ico{position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--tx3);pointer-events:none}
        .audit-flt-sel{width:100%;padding:8px 11px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf);color:var(--tx2);font-size:11.5px;outline:none;cursor:pointer;transition:border-color .15s}
        .audit-flt-sel:focus{border-color:var(--ac)}
        /* Panel */
        .audit-panel{background:var(--sf);border:1px solid var(--br);border-radius:var(--r);overflow:hidden;box-shadow:0 1px 6px rgba(0,0,0,.04)}
        .audit-panel-hd{padding:11px 16px;border-bottom:1px solid var(--br);display:flex;align-items:center;justify-content:space-between;background:var(--sf2)}
        .audit-panel-title{font-size:12px;font-weight:700;color:var(--tx);letter-spacing:.1px}
        .audit-count-pill{font-size:10px;color:var(--tx3);background:var(--bg);border:1px solid var(--br);border-radius:20px;padding:2px 10px}
        /* Date separator */
        .audit-date-sep{padding:6px 16px;background:var(--bg);border-bottom:1px solid var(--br);font-size:9.5px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:1.2px;display:flex;align-items:center;gap:8px}
        .audit-date-sep::after{content:'';flex:1;height:1px;background:var(--br)}
        /* Entry card */
        .audit-log-entry{display:grid;grid-template-columns:auto 1fr auto;gap:0;border-bottom:1px solid var(--br);transition:background .1s;align-items:stretch;position:relative}
        .audit-log-entry:last-child{border-bottom:none}
        .audit-log-entry:hover{background:var(--sf2)}
        .audit-log-entry:hover .ale-del{opacity:1;pointer-events:auto}
        /* Left accent bar */
        .ale-accent{width:3px;background:var(--ale-cl,var(--br2));flex-shrink:0;border-radius:0}
        /* Body */
        .ale-body{padding:11px 14px;min-width:0;display:flex;flex-direction:column;gap:3px}
        .ale-top{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
        .ale-who{font-size:12px;font-weight:700;color:var(--tx);white-space:nowrap}
        .ale-who-sep{font-size:10px;color:var(--tx3)}
        .ale-tag{font-size:9px;font-weight:700;padding:2px 7px;border-radius:4px;text-transform:uppercase;letter-spacing:.6px;border:1px solid transparent;white-space:nowrap}
        .ale-text{font-size:12px;color:var(--tx2);line-height:1.45}
        .ale-text strong{font-weight:700;color:var(--tx)}
        .ale-time{font-size:10px;color:var(--tx3);display:flex;align-items:center;gap:4px;margin-top:1px}
        /* Right side — timestamp + delete */
        .ale-right{display:flex;flex-direction:column;align-items:flex-end;justify-content:space-between;padding:11px 14px 11px 0;gap:6px;flex-shrink:0}
        .ale-ts{font-size:10px;color:var(--tx3);white-space:nowrap;text-align:right}
        .ale-del{opacity:0;transition:opacity .15s;width:24px;height:24px;border-radius:6px;border:1px solid var(--br);background:var(--sf);color:var(--tx3);cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;pointer-events:none}
        .ale-del:hover{background:var(--c-rose);color:var(--ro);border-color:var(--cr)}
        /* Empty state */
        .audit-empty{text-align:center;padding:52px 20px}
        .audit-empty-ico{font-size:34px;margin-bottom:10px;opacity:.3}
        .audit-empty-t{font-size:14px;font-weight:700;color:var(--tx2);margin-bottom:4px}
        .audit-empty-s{font-size:12px;color:var(--tx3)}
        /* Pagination */
        .audit-pagination{padding:10px 16px;border-top:1px solid var(--br);display:flex;align-items:center;justify-content:space-between;background:var(--sf2);gap:8px}
        .audit-pg-info{font-size:11px;color:var(--tx3);white-space:nowrap}
        .audit-pg-btns{display:flex;gap:3px}
        .audit-pg-btn{min-width:27px;height:27px;padding:0 6px;border-radius:6px;border:1px solid var(--br);background:var(--sf);color:var(--tx2);cursor:pointer;font-size:11px;display:flex;align-items:center;justify-content:center;transition:all .12s}
        .audit-pg-btn:hover{background:var(--sf2);border-color:var(--br2)}
        .audit-pg-btn.apg-on{background:var(--ac);color:#fff;border-color:var(--ac)}
        .audit-pg-btn:disabled{opacity:.3;cursor:default;pointer-events:none}
        /* ── PWA ─────────────────────────────────────────────── */
        .pwa-banner{display:none;position:fixed;bottom:16px;left:50%;transform:translateX(-50%);background:var(--ac);color:#fff;border-radius:12px;padding:12px 20px;font-size:13px;font-weight:600;gap:10px;align-items:center;box-shadow:0 4px 20px rgba(61,111,240,.35);z-index:9999;cursor:pointer;max-width:340px;width:90%}
        .pwa-banner.show{display:flex}

        @media(max-width:1100px){
            .gm,.g2,.g3,.g4{grid-template-columns:1fr}
            #dashBatchCards{grid-template-columns:repeat(2,1fr) !important}
            #dashRowA{grid-template-columns:1fr 1fr !important}
        }
        @media(max-width:768px){
            #dashRowA{grid-template-columns:1fr !important}
        }

        /* ── PRINT STYLES ──────────────────────────────────────────────── */
        @media print {
            /* Hide everything except the report output panel */
            body > *:not(#print-report-root) { display: none !important; }
            #print-report-root { display: block !important; }

            /* Reset page */
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { background: #fff !important; color: #1e293b !important; font-family: -apple-system, sans-serif; }

            /* Print header */
            .prh { display: flex !important; }
            .prh-logo { width: 40px; height: 40px; }

            /* Tables */
            table { border-collapse: collapse !important; width: 100% !important; page-break-inside: auto; }
            tr { page-break-inside: avoid; }
            th, td { border: 1px solid #e2e8f0 !important; padding: 6px 9px !important; font-size: 10px !important; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }

            /* Hide interactive elements */
            button, .btn, .mc, [onclick] { display: none !important; }

            /* Stat cards — keep visible */
            .sc { border: 1px solid #e2e8f0 !important; break-inside: avoid; }

            /* Progress bars — keep colors */
            .cat-bar-fill { print-color-adjust: exact !important; }

            /* Page breaks */
            .print-break { page-break-before: always; }

            /* Hide sticky/overflow wrappers */
            .tw { overflow: visible !important; }
        }
    
        /* ── Command bar ── */
        .cmd-bar{display:flex;align-items:center;gap:9px;width:300px;flex-shrink:0;background:#eef1fb;border:1px solid #dde3f5;border-radius:999px;padding:7px 10px 7px 14px;cursor:pointer;color:#8a93ad;font-family:inherit;font-size:13px;transition:all .18s;text-align:left}
        .cmd-bar:hover{border-color:var(--ac);background:#fff;box-shadow:0 0 0 3px rgba(61,111,240,.08)}
        .cmd-bar .mi{color:#3f4a6b;font-size:19px}
        .cmd-txt{flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .cmd-kbd{font-family:'JetBrains Mono',monospace;font-size:10.5px;color:#64748b;background:#fff;border:1px solid #dde3f5;border-radius:6px;padding:2px 7px;white-space:nowrap}
        .cmd-ov{position:fixed;inset:0;background:rgba(15,23,42,.45);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);display:none;align-items:flex-start;justify-content:center;padding-top:12vh;z-index:1000}
        .cmd-ov.show{display:flex;animation:cmdIn .18s ease}
        @keyframes cmdIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:none}}
        .cmd-box{width:min(620px,92vw);background:#fff;border-radius:16px;box-shadow:0 30px 80px rgba(15,23,42,.35);overflow:hidden;border:1px solid #e2e7f0}
        .cmd-in{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid #e2e7f0}
        .cmd-in .mi{color:var(--ac);font-size:21px}
        #cmdInput{flex:1;border:0;outline:0;font-size:15px;font-family:inherit;color:var(--tx);background:transparent}
        .cmd-list{max-height:52vh;overflow:auto;padding:6px}
        .cmd-grp{font-size:10.5px;letter-spacing:.08em;text-transform:uppercase;color:var(--tx3);padding:10px 10px 4px;font-weight:700}
        .cmd-item{display:flex;align-items:center;gap:12px;padding:9px 10px;border-radius:10px;cursor:pointer;font-size:13.5px;color:var(--tx2)}
        .cmd-item .mi{font-size:19px;color:var(--tx3);width:24px;text-align:center}
        .cmd-item.sel{background:linear-gradient(90deg,rgba(61,111,240,.12),rgba(124,58,237,.08));color:var(--tx)}
        .cmd-item.sel .mi{color:var(--ac)}
        .cmd-item small{margin-left:auto;color:var(--tx3);font-size:11px}
        .cmd-empty{padding:26px;text-align:center;color:var(--tx3);font-size:13px}
        .cmd-foot{display:flex;gap:16px;padding:10px 16px;border-top:1px solid #e2e7f0;background:#f8faff;font-size:11.5px;color:var(--tx3)}
        .cmd-foot kbd{font-family:'JetBrains Mono',monospace;font-size:10.5px;background:#fff;border:1px solid #dde3f5;border-radius:5px;padding:1px 5px;margin-right:3px;color:var(--tx2)}
        /* ── Emoji → icon (added by the icon fixer) ── */
        .ic-emo{font-size:1.15em!important;vertical-align:-.2em;margin-right:.3em;color:inherit}

        /* ═══════════ PREMIUM MODAL SKIN (all dialogs) ═══════════ */
        .mo{background:rgba(9,14,32,.52);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);padding:20px}
        .mo.open{animation:moFade .22s ease}
        @keyframes moFade{from{opacity:0}to{opacity:1}}
        .md{border-radius:20px;border:1px solid rgba(255,255,255,.7);box-shadow:0 40px 90px -20px rgba(9,14,32,.45),0 0 0 1px rgba(15,23,42,.04);background:#fff;animation:mPop .3s cubic-bezier(.2,.8,.2,1)}
        @keyframes mPop{from{opacity:0;transform:translateY(18px) scale(.97)}to{opacity:1;transform:none}}
        .md::before{content:"";display:block;height:3px;flex-shrink:0;background:linear-gradient(90deg,#3d6ff0,#7c3aed,#06b6d4);background-size:200% 100%;animation:mBar 6s linear infinite}
        @keyframes mBar{from{background-position:0 0}to{background-position:200% 0}}
        .mh{background:linear-gradient(180deg,#fbfcff,#f4f7fd);border-bottom:1px solid #e8edf7;padding:18px 22px}
        .mt{font-family:var(--fb),system-ui,-apple-system,sans-serif;font-size:16.5px;font-weight:700;letter-spacing:-.01em;color:#0f172a;display:flex;align-items:center;gap:0}
        .mt > .mi:first-child{width:36px;height:36px;border-radius:11px;display:inline-flex!important;align-items:center;justify-content:center;background:linear-gradient(135deg,rgba(61,111,240,.14),rgba(124,58,237,.12));color:#3d6ff0!important;font-size:19px!important;margin-right:12px!important;box-shadow:inset 0 0 0 1px rgba(61,111,240,.12)}
        .mc{width:32px;height:32px;border-radius:10px;background:#fff;border:1px solid #e2e8f3;color:#64748b;box-shadow:0 1px 2px rgba(15,23,42,.05)}
        .mc:hover{background:#fef2f2;color:#dc2626;border-color:#fecaca;transform:rotate(90deg)}
        .mc .mi{font-size:18px}
        .mb{padding:22px 24px 6px;background:#fff;scrollbar-width:thin;scrollbar-color:#cfd7e6 transparent}
        .mb::-webkit-scrollbar{width:8px}.mb::-webkit-scrollbar-thumb{background:#d6deeb;border-radius:8px;border:2px solid #fff}
        .mf{background:linear-gradient(180deg,#fafbff,#f5f7fd);border-top:1px solid #e8edf7;padding:14px 24px;gap:10px}
        .mf .btn{padding:9px 16px;border-radius:11px;font-size:12.5px;letter-spacing:.01em}
        .mf .btn.bp{background:linear-gradient(135deg,#3d6ff0,#5b5bd6);box-shadow:0 8px 18px -6px rgba(61,111,240,.55)}
        .mf .btn.bp:hover{transform:translateY(-1px);box-shadow:0 12px 22px -8px rgba(61,111,240,.6)}
        .mf .btn.bg{background:#fff;border:1px solid #dfe5f1;color:#334155;box-shadow:0 1px 2px rgba(15,23,42,.04)}
        .mf .btn.bg:hover{background:#f1f5fb;color:#0f172a}
        .mf .btn.bd{box-shadow:0 8px 18px -6px rgba(220,38,38,.45)}
        .btn{transition:all .18s cubic-bezier(.2,.8,.2,1)}
        .btn:active{transform:scale(.98)}
        .btn:disabled{opacity:.55;cursor:not-allowed;transform:none}
        .fg{gap:16px 16px}
        .fgi{gap:6px}
        .md label,.mb label{font-size:11.5px;font-weight:600;color:#475569;letter-spacing:.02em}
        .mb input:not([type=checkbox]):not([type=radio]),.mb select,.mb textarea{
            padding:10px 13px;border:1px solid #dfe5f1;border-radius:12px;background:#f9fbff;color:#0f172a;font-size:13px;
            box-shadow:inset 0 1px 2px rgba(15,23,42,.03);transition:border-color .18s,box-shadow .18s,background .18s}
        .mb input:not([type=checkbox]):not([type=radio]):hover,.mb select:hover,.mb textarea:hover{border-color:#c9d3e6;background:#fff}
        .mb input:focus,.mb select:focus,.mb textarea:focus{border-color:#3d6ff0;background:#fff;box-shadow:0 0 0 4px rgba(61,111,240,.12)}
        .mb input::placeholder,.mb textarea::placeholder{color:#94a3b8}
        .mb select{appearance:none;-webkit-appearance:none;padding-right:34px;cursor:pointer;
            background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1.5l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
            background-repeat:no-repeat;background-position:right 12px center}
        .mb input[type=checkbox],.mb input[type=radio]{accent-color:#3d6ff0;width:16px;height:16px;cursor:pointer}
        .mb textarea{min-height:84px;resize:vertical}
        .mb .sdiv,.md .sdiv{font-size:10.5px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:#64748b;margin:18px 0 10px;display:flex;align-items:center;gap:8px}
        .mb .sdiv::after,.md .sdiv::after{content:"";flex:1;height:1px;background:linear-gradient(90deg,#e2e8f3,transparent)}
        .mb p, .mb small{line-height:1.5}
        @media (max-width:640px){.md{border-radius:16px}.mb{padding:18px 16px 4px}.mh{padding:14px 16px}.mf{padding:12px 16px}.fg{grid-template-columns:1fr}}

        /* ═══════════ RESPONSIVE / MOBILE ═══════════ */
        .tb-menu,.sb-scrim{display:none}
        .sb{height:100dvh}
        @media (max-width:900px){
            .sb{transform:translateX(-102%);transition:transform .28s cubic-bezier(.2,.8,.2,1),box-shadow .28s;width:min(264px,80vw)!important;z-index:400!important;box-shadow:none}
            .sb.open{transform:none;box-shadow:24px 0 60px -10px rgba(9,14,32,.45)}
            .sb-collapse-btn{display:none!important}
            .main,.sb.collapsed+.main{margin-left:0!important}
            .tb-menu{display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;width:38px;height:38px;border-radius:11px;border:1px solid #dfe5f1;background:#fff;color:#334155;cursor:pointer;box-shadow:0 1px 2px rgba(15,23,42,.05)}
            .tb-menu .mi{font-size:21px}
            .sb-scrim{display:block;position:fixed;inset:0;z-index:390;background:rgba(9,14,32,.5);backdrop-filter:blur(3px);-webkit-backdrop-filter:blur(3px);opacity:0;pointer-events:none;transition:opacity .25s ease}
            .sb-scrim.show{opacity:1;pointer-events:auto}
            .topbar{height:auto!important;min-height:60px;padding:10px 12px!important;gap:8px!important}
            .topbar #topTitle{font-size:17px!important;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0}
            .tb-hide{display:none!important}
            .cmd-bar{width:auto!important;padding:7px!important;flex-shrink:0}
            .cmd-bar .cmd-txt,.cmd-bar .cmd-kbd{display:none}
            .cmd-bar .mi{font-size:20px}
            .greet-hdr{flex-wrap:wrap;gap:10px}
            .grid-cols-4,.grid-cols-3,.grid-cols-8{grid-template-columns:repeat(2,minmax(0,1fr))!important}
            #dashRowA{grid-template-columns:1fr!important}
            .stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
            .tw table{min-width:640px}
        }
        @media (max-width:640px){
            .content{padding:14px 12px 96px!important}
            .topbar{padding:8px 12px!important;gap:6px!important}
            .tb-lbl{display:none}
            .btn{min-height:36px}
            .sec-hd{align-items:stretch}
            .sec-hd .btn,.sec-hd button{flex:1 1 auto;justify-content:center}
            .grid-cols-2,.grid-cols-3,.grid-cols-4,.grid-cols-8,.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
            .stats-grid{gap:10px!important}
            input,select,textarea{font-size:16px!important}
            .md,.md.wide,.md.lg{max-width:100%!important;width:100%;max-height:92vh;max-height:92dvh;border-radius:20px 20px 0 0!important}
            .mo{align-items:flex-end!important;padding:0!important}
            .mb{padding:16px 16px 4px!important}
            .mh{padding:14px 16px!important}
            .mf{flex-wrap:wrap;padding:12px 16px!important;gap:8px!important}
            .mf .btn{flex:1 1 auto;justify-content:center}
            .toast-wrap{left:12px;right:12px;bottom:12px;align-items:stretch}
            .cmd-ov{padding-top:5vh}
            .cmd-box{width:94vw}
        }
        @media (max-width:380px){
            .grid-cols-2,.grid-cols-3,.grid-cols-4,.grid-cols-8,.stats-grid{grid-template-columns:1fr!important}
        }

        /* ═══════════ DASHBOARD — MOBILE LAYOUT ═══════════ */
        @media (max-width:900px){
            /* the 3-column analytics row (revenue / batch chart / fee trend) stacks */
            [style*="grid-template-columns:1fr 1fr 1fr"]{grid-template-columns:1fr!important}
            #dashRowA{grid-template-columns:1fr!important}
        }
        @media (max-width:640px){
            /* top bar: keep title, search, bell, enroll, avatar; drop the crowded extras */
            .topbar .btn.bwa,
            .topbar button[title="Connect WhatsApp QR"]{display:none!important}
            .topbar #topTitle{font-size:16px!important}
            #dashStats{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:10px!important}
            .greet-hdr{padding:14px 16px!important}
            .greet-hdr .gt-val{font-size:18px!important}
        }
        @media (max-width:480px){
            #dashStats{grid-template-columns:1fr!important}
        }

        /* ═══════════ FEE OVERVIEW + EXPENSES — MOBILE ═══════════ */
        @media (max-width:900px){
            /* fee records: search and filter tabs get their own full-width rows */
            #page-fees .panel > .ph{flex-wrap:wrap;gap:10px}
            #page-fees .panel > .ph > .pt{flex:1 1 100%}
            #page-fees .panel > .ph > div{flex:1 1 100%;flex-wrap:wrap}
            #page-fees .panel > .ph input{flex:1 1 100%;width:100%!important;font-size:16px!important}
            #page-fees .tabs{flex:1 1 100%;overflow-x:auto;scrollbar-width:none}
            #page-fees .tabs::-webkit-scrollbar{display:none}
            #page-fees .tab{flex:0 0 auto}
            /* first column (student name) stays visible while the table scrolls sideways */
            #page-fees .tw table th:first-child,
            #page-fees .tw table td:first-child{position:sticky;left:0;z-index:1;background:#fff;box-shadow:6px 0 10px -8px rgba(15,23,42,.18)}
            #page-fees .tw table th:first-child{background:#f8faff}
            #page-fees .pag{flex-wrap:wrap;justify-content:center}
            #page-fees .pag-b{flex:1 1 100%;justify-content:center;flex-wrap:wrap}
            /* expenses summary: three compact tiles */
            #page-expenses .stats-grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}
            #page-expenses .panel > .ph{flex-wrap:wrap;gap:10px}
            #page-expenses .panel > .ph > .pt{flex:1 1 100%}
            #page-expenses #exCatF{flex:1 1 100%;width:100%;font-size:16px!important;padding:10px 12px!important}
        }
        @media (max-width:640px){
            #page-fees .stats-grid,
            #page-expenses .stats-grid{gap:8px!important;margin-bottom:14px!important}
            #page-fees .stats-grid .sc,
            #page-expenses .stats-grid .sc{padding:12px!important}
            #page-fees .stats-grid .s-vl,
            #page-expenses .stats-grid .s-vl{font-size:17px!important}
            #page-expenses .stats-grid .s-lb{font-size:10px!important;line-height:1.3}
            #page-expenses .ei2{flex-wrap:wrap;gap:8px;padding:10px 12px!important}
            #page-expenses .ei2 .ea{margin-left:auto}
            #page-expenses .ei2 button{align-self:center;height:auto;min-height:0;padding:4px 8px!important;margin-left:0!important}
            #page-fees .sec-hd > div:last-child,
            #page-expenses .sec-hd > button{width:100%}
            #page-fees .sec-hd > div:last-child .btn{flex:1 1 auto;justify-content:center}
            #page-expenses .sec-hd > button{justify-content:center;min-height:42px}
        }

        /* ═══════════ DASHBOARD ROW C (Fee Overview + Expense Tracker) — one column on phones ═══════════ */
        @media (max-width:640px){
            #dashRowC{grid-template-columns:minmax(0,1fr)!important;gap:22px!important}
            #dashRowC .sec-hd{flex-wrap:wrap;gap:10px}
            #dashRowC .sec-hd > button{width:100%;justify-content:center;min-height:40px}
            #dashRowC .panel{border-radius:16px}
        }

        /* ═══════════ TOP BAR QUICK ACTIONS (desktop) ═══════════ */
        .qa-wrap{position:relative;flex-shrink:0}
        .qa-btn{width:36px;height:36px;border-radius:10px;border:none;background:var(--ac);color:#fff;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 2px 6px rgba(61,111,240,.3);transition:background .15s,transform .15s}
        .qa-btn:hover{background:var(--ac2);transform:translateY(-1px)}
        .qa-btn .mi{font-size:19px}
        .qa-menu{display:none;position:absolute;right:0;top:calc(100% + 8px);width:236px;background:#fff;border:1px solid var(--br);border-radius:14px;box-shadow:var(--sh2);padding:6px;z-index:300}
        .qa-menu.open{display:block;animation:qaIn .16s ease both}
        @keyframes qaIn{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}
        .qa-hd{font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:var(--tx3);padding:8px 10px 6px}
        .qa-menu button{display:flex;align-items:center;gap:11px;width:100%;padding:8px 10px;border:none;background:transparent;border-radius:9px;cursor:pointer;font-family:var(--fb);font-size:13px;font-weight:600;color:var(--tx2);text-align:left;transition:background .12s}
        .qa-menu button:hover,.qa-menu button:focus-visible{background:var(--sf2);color:var(--tx);outline:none}
        .qa-ic{width:30px;height:30px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
        .qa-ic .mi{font-size:17px}
        .qa-sep{height:1px;background:var(--br);margin:5px 6px}
        @media (max-width:900px){ .qa-wrap{display:none!important} }
        .id-badge .mi{color:var(--ac);font-size:15px}
        .avh{padding:10px 12px 10px;display:flex;flex-direction:column;gap:9px}
        .avh-r1{display:flex;align-items:center;gap:10px;min-width:0}
        .avh-logo{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--ac),var(--vi));color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0}
        .avh-logo img{width:100%;height:100%;object-fit:contain;background:#fff}
        .avh-nm{font-size:13px;font-weight:700;color:var(--tx);min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .avh-id{display:inline-flex;align-items:center;gap:6px;font-family:var(--fm);font-size:12px;font-weight:700;color:var(--ac);padding:4px 9px;border:1px solid rgba(61,111,240,.3);background:rgba(61,111,240,.08);border-radius:8px}
        .avh-id .mi{font-size:14px;color:var(--ac)}
        .avh-dot{width:6px;height:6px;border-radius:50%;background:var(--ac)}

        /* ═══════════ ACTIVE BRANCH BADGE (top bar) ═══════════ */
        .tb-branch{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:999px;background:#eef3ff;color:#2456e6;font-size:14px;font-weight:700;white-space:nowrap;max-width:260px;overflow:hidden;text-overflow:ellipsis}
        .tb-branch .mi{font-size:17px}
        /* ═══════════ SIDEBAR BRANCH SWITCHER (reference design) ═══════════ */
        .sb-br-lb{font-size:9.5px;font-weight:700;letter-spacing:.9px;text-transform:uppercase;color:#6b76a2;margin-bottom:6px}
        .sb-br{position:relative}
        .sb-br-card{width:100%;display:flex;align-items:center;gap:10px;padding:10px 10px 10px 10px;border-radius:14px;background:#1d2640;border:1px solid #2c3858;color:#e7ecff;cursor:pointer;text-align:left;font:inherit;transition:border-color .15s,box-shadow .15s}
        .sb-br-card:hover{border-color:#3b4b78}
        .sb-br-card[aria-expanded="true"]{border-color:#4f7cff;box-shadow:0 0 0 3px rgba(79,124,255,.18)}
        .sb-br-card.static{cursor:default}
        .sb-br-ic{position:relative;width:40px;height:40px;border-radius:12px;flex-shrink:0;display:flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--bc) 18%,transparent);color:var(--bc)}
        .sb-br-ic .mi{font-size:20px}
        .sb-br-live{position:absolute;right:-2px;bottom:-2px;width:10px;height:10px;border-radius:50%;background:#22c55e;border:2px solid #1d2640}
        .sb-br-tx{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
        .sb-br-nm{font-size:14px;font-weight:700;color:#f1f4ff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.2}
        .sb-br-sub{font-size:11.5px;color:#8f9bc0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.2}
        .sb-br-pill{font-size:10.5px;font-weight:700;padding:3px 9px;border-radius:999px;background:#2a3557;color:#c7d2f5;border:1px solid #3a4777;flex-shrink:0}
        .sb-br-chev{font-size:20px;color:#8f9bc0;flex-shrink:0;transition:transform .2s}
        .sb-br-card[aria-expanded="true"] .sb-br-chev{transform:rotate(180deg)}
        .sb-br-menu{margin-top:8px;padding:6px;border-radius:14px;background:#161d33;border:1px solid #2c3858;box-shadow:0 14px 30px -10px rgba(0,0,0,.45)}
        .sb-br-menu[hidden]{display:none}
        .sb-br-hd{font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:#6b76a2;padding:8px 8px 6px}
        .sb-br-row{margin:0}
        .sb-br-opt{width:100%;display:flex;align-items:center;gap:10px;padding:8px;border-radius:10px;background:transparent;border:0;color:inherit;cursor:pointer;text-align:left;font:inherit}
        .sb-br-opt:hover{background:#222b47}
        .sb-br-row.on .sb-br-opt{background:#1e3a8a;box-shadow:inset 3px 0 0 #4f7cff;cursor:default}
        .sb-br-row.on .sb-br-opt:hover{background:#1e3a8a}
        .sb-br-tick{font-size:18px;color:#8f9bc0;flex-shrink:0}
        .sb-br-row.on .sb-br-tick{color:#8fb0ff}

        /* ═══════════ RENEWAL PAGE (reference design) ═══════════ */
        .rw-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:14px}
        .rw-kpi{display:flex;align-items:center;gap:14px;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:16px 18px;box-shadow:0 1px 2px rgba(15,23,42,.05);min-width:0}
        .rw-kpi-ic{width:50px;height:50px;border-radius:14px;flex-shrink:0;display:flex;align-items:center;justify-content:center;color:#fff;box-shadow:0 8px 16px -8px rgba(15,23,42,.45)}
        .rw-kpi-ic .mi{font-size:24px;color:#fff}
        .rw-kpi-mid{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px}
        .rw-kpi-lb{font-size:11.5px;color:#64748b;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .rw-kpi-vl{font-size:22px;font-weight:800;color:#0f172a;line-height:1.1;white-space:nowrap}
        .rw-kpi-end{display:flex;flex-direction:column;align-items:flex-end;gap:6px;flex-shrink:0}
        .rw-pill{font-size:10.5px;font-weight:700;padding:3px 9px;border-radius:999px;white-space:nowrap}
        .rw-pill.g{background:#dcfce7;color:#15803d}.rw-pill.y{background:#fef3c7;color:#b45309}.rw-pill.r{background:#fee2e2;color:#b91c1c}.rw-pill.b{background:#dbeafe;color:#1d4ed8}.rw-pill.n{background:#f1f5f9;color:#475569}
        .rw-kpi-note{font-size:10.5px;color:#94a3b8;white-space:nowrap}
        .rw-grid{display:grid;grid-template-columns:minmax(0,0.9fr) minmax(0,1.6fr) minmax(0,1fr);gap:14px;align-items:start}
        .rw-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:16px;box-shadow:0 1px 2px rgba(15,23,42,.05);min-width:0}
        .rw-hd{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:12px}
        .rw-t{font-size:14px;font-weight:800;color:#0f172a}
        .rw-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
        .rw-tab{font:inherit;font-size:11.5px;font-weight:600;padding:5px 10px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#475569;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
        .rw-tab.on{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8}
        .rw-tab em{font-style:normal;font-size:10px;font-weight:700;background:#e2e8f0;color:#334155;border-radius:999px;padding:0 6px}
        .rw-tab.on em{background:#1d4ed8;color:#fff}
        .rw-legend{display:flex;gap:10px;flex-wrap:wrap;font-size:10.5px;color:#64748b;margin-bottom:10px}
        .rw-legend span{display:inline-flex;align-items:center;gap:5px}
        .rw-legend i{width:9px;height:9px;border-radius:3px;display:inline-block}
        .rw-seats{display:grid;grid-template-columns:repeat(auto-fill,minmax(68px,1fr));gap:8px;max-height:520px;overflow:auto;padding:2px}
        .rw-seat{border-radius:10px;padding:7px 4px;text-align:center;font-size:11px;font-weight:700;border:1.5px solid;min-height:50px;display:flex;flex-direction:column;justify-content:center;gap:2px;cursor:default;font-family:inherit;background:#fff}
        .rw-seat small{font-size:9.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;opacity:.85}
        .rw-seat.ok{background:#f0fdf4;border-color:#86efac;color:#15803d;cursor:pointer}
        .rw-seat.gr{background:#fffbeb;border-color:#fcd34d;color:#b45309;cursor:pointer}
        .rw-seat.od{background:#fef2f2;border-color:#fca5a5;color:#b91c1c;cursor:pointer}
        .rw-seat.vac{background:#f8fafc;border-style:dashed;border-color:#cbd5e1;color:#94a3b8}
        .rw-seat.sel{box-shadow:0 0 0 3px rgba(59,130,246,.35)}
        .rw-table-wrap{overflow-x:auto;margin:0 -4px}
        .rw-table{width:100%;border-collapse:collapse;min-width:440px;font-size:12px}
        .rw-table th{font-size:9px;letter-spacing:.5px;text-transform:uppercase;color:#94a3b8;font-weight:700;text-align:left;padding:8px 6px;white-space:nowrap;border-bottom:1px solid #e5e7eb}
        .rw-table td{padding:8px 6px;border-bottom:1px solid #f1f5f9;vertical-align:middle;color:#334155}
        .rw-table tr.row{cursor:pointer}
        .rw-table tr.row:hover td{background:#f8fafc}
        .rw-table tr.row.sel td{background:#eff6ff}
        .rw-table tr.row.od td:first-child{box-shadow:inset 3px 0 0 #dc2626}
        .rw-table tr.row.gr td:first-child{box-shadow:inset 3px 0 0 #f59e0b}
        /* Overdue rows use the same red as the overdue seat tile */
        .rw-table tr.row.od td{background:#fef2f2}
        .rw-table tr.row.od:hover td{background:#fee2e2}
        .rw-table tr.row.od.sel td{background:#fecaca}
        .rw-table tr.row.od td:first-child{box-shadow:inset 3px 0 0 #dc2626}
        /* Queue shows about 9 rows, then scrolls; header stays visible */
        #rwQueue .rw-table-wrap{max-height:none;overflow-y:visible;margin:0;border:1px solid #e5e7eb;border-radius:12px;scrollbar-width:thin}
        #rwQueue .rw-table thead th{position:sticky;top:0;background:#fff;z-index:1;box-shadow:inset 0 -1px 0 #e5e7eb}
        /* Rounded, bordered cards and inner boxes */
        .rw-seat{border-radius:10px!important}
        .rw-prev,.rd-card,.rd-ext{border-radius:12px!important}
        .rw-prev{border:1px solid #e5e7eb}
        .rd-card{border:1px solid #e5e7eb}
        .rd-ext{border:1px solid #bfdbfe}
        #rwQueue .rw-foot{border-top:1px solid #eef2f7;margin-top:6px;padding-top:8px}
        .rw-who{display:flex;align-items:center;gap:8px;min-width:0}
        .rw-av{width:28px;height:28px;border-radius:50%;color:#fff;font-size:10.5px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .rw-nm{font-weight:700;color:#0f172a;white-space:nowrap}
        .rw-sub{font-size:10.5px;color:#94a3b8;white-space:nowrap}
        .rw-act{display:flex;gap:5px;flex-wrap:nowrap}
        .rw-btn{font:inherit;font-size:10.5px;font-weight:700;padding:4px 7px;border-radius:7px;border:1px solid #cbd5e1;background:#fff;color:#334155;cursor:pointer;white-space:nowrap}
        .rw-btn:hover{border-color:#94a3b8}
        .rw-btn.pri{background:#2563eb;border-color:#2563eb;color:#fff}
        .rw-btn.pri:hover{background:#1d4ed8}
        .rw-btn.dng{color:#b91c1c;border-color:#fecaca;background:#fff5f5}
        .rw-foot{font-size:10.5px;color:#94a3b8;margin-top:10px}
        .rw-dh{display:flex;align-items:center;gap:10px;margin-bottom:10px}
        .rw-dh .rw-av{width:40px;height:40px;font-size:13px}
        .rw-dh-tx{flex:1;min-width:0}
        .rw-dh-nm{font-size:14px;font-weight:800;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .rw-dh-sub{font-size:11px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .rw-phone{font-size:11.5px;color:#475569;margin-bottom:12px}
        .rw-sec{font-size:10px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;color:#64748b;margin:14px 0 8px}
        .rw-steps{display:grid;grid-template-columns:repeat(4,1fr);gap:4px;position:relative;margin-top:6px}
        .rw-steps::before{content:"";position:absolute;left:12%;right:12%;top:8px;height:2px;background:#e2e8f0}
        .rw-step{display:flex;flex-direction:column;align-items:center;gap:5px;text-align:center;position:relative;z-index:1}
        .rw-dot{width:16px;height:16px;border-radius:50%;background:#fff;border:2px solid #cbd5e1;box-sizing:border-box}
        .rw-step.done .rw-dot{background:#16a34a;border-color:#16a34a}
        .rw-step.now .rw-dot{background:#fff;border-color:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.18)}
        .rw-step.now.warn .rw-dot{border-color:#dc2626;box-shadow:0 0 0 4px rgba(220,38,38,.18)}
        .rw-step b{font-size:9.5px;color:#334155;line-height:1.2}
        .rw-step span{font-size:8.5px;color:#94a3b8;line-height:1.2}
        .rw-prev{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;font-size:11.5px;color:#334155;display:flex;flex-direction:column;gap:6px}
        .rw-prev .row{display:flex;justify-content:space-between;gap:8px}
        .rw-prev strong{color:#0f172a}
        .rw-cta{width:100%;margin-top:12px;font:inherit;font-size:12.5px;font-weight:700;padding:11px;border-radius:10px;border:0;background:#2563eb;color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px}
        .rw-cta:hover{background:#1d4ed8}
        .rw-2 {display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
        .rw-2 .rw-btn{padding:9px;font-size:11.5px;text-align:center}
        .rw-empty{text-align:center;color:#94a3b8;font-size:12px;padding:40px 10px}
        @media(max-width:1100px){.rw-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.rw-grid{grid-template-columns:minmax(0,1fr)}}
        @media(max-width:560px){.rw-kpis{grid-template-columns:minmax(0,1fr);gap:10px}.rw-kpi{padding:12px 14px}.rw-kpi-ic{width:42px;height:42px}.rw-kpi-vl{font-size:18px}.rw-card{padding:14px}}

        /* ═══════════ SEAT HOLD MODAL + ROW MENU ═══════════ */
        .rw-more{width:30px;height:28px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#475569;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;padding:0;flex-shrink:0}
        .rw-more .mi{font-size:18px}
        .rw-more:hover{background:#f1f5f9}
        .rw-menu{position:fixed;display:none;z-index:900;min-width:220px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 18px 40px -12px rgba(15,23,42,.35);padding:6px}
        .rw-menu.open{display:block}
        .rw-mi{display:flex;align-items:center;gap:10px;width:100%;padding:9px 10px;border:0;background:none;border-radius:8px;font:inherit;font-size:12.5px;color:#334155;cursor:pointer;text-align:left}
        .rw-mi:hover{background:#f1f5f9}
        .rw-mi .mi{color:#2563eb;font-size:18px}
        .rw-mi.dng,.rw-mi.dng .mi{color:#b91c1c}
        .rw-pill.v{background:#ede9fe;color:#6d28d9}
        .rw-table tr.row.hd td:first-child{box-shadow:inset 3px 0 0 #7c3aed}
        .rw-3{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
        .rw-3 .wide{grid-column:1/-1}
        .rw-3 .rw-btn{padding:9px;font-size:11.5px;text-align:center;display:inline-flex;align-items:center;justify-content:center;gap:4px}
        .rw-btn.pri.wide{background:#2563eb;color:#fff;border-color:#2563eb}
        .hd-card{display:flex;gap:12px;align-items:center;border:1px solid #e5e7eb;border-radius:14px;padding:12px;margin-bottom:12px;background:#fff}
        .hd-av{width:44px;height:44px;font-size:14px}
        .hd-lbl{font-size:11.5px;font-weight:700;color:#334155;margin:14px 0 6px}
        .hd-lbl b{color:#dc2626}
        .hd-chips{display:flex;gap:6px;flex-wrap:wrap}
        .rw-hchip{font:inherit;font-size:11.5px;font-weight:600;padding:6px 10px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#334155;cursor:pointer;display:inline-flex;align-items:center;gap:4px}
        .rw-hchip.on{background:#2563eb;border-color:#2563eb;color:#fff}
        .rw-hchip small{opacity:.85;font-weight:500}
        .rw-hchip .mi{font-size:14px}
        .hd-gate{display:grid;grid-template-columns:1fr 1fr;gap:10px}
        .hd-opt{border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;cursor:pointer;display:flex;gap:10px;background:#fff}
        .hd-opt.on{border-color:#7dd3fc;background:#f0f9ff;box-shadow:0 0 0 2px rgba(14,165,233,.12)}
        .hd-opt .dot{width:16px;height:16px;border-radius:50%;border:2px solid #cbd5e1;flex-shrink:0;margin-top:2px;box-sizing:border-box}
        .hd-opt.on .dot{border:5px solid #2563eb}
        .hd-opt b{font-size:12px;color:#0f172a;display:block}
        .hd-opt span{font-size:10.5px;color:#64748b;line-height:1.35;display:block;margin-top:2px}
        .hd-input{width:100%;padding:9px 11px;border:1px solid #cbd5e1;border-radius:10px;font:inherit;font-size:12.5px;color:#0f172a;background:#fff;box-sizing:border-box}
        .hd-note{font-size:10.5px;color:#64748b;margin-top:4px}
        .hd-notify{display:flex;gap:8px;align-items:flex-start;font-size:12px;color:#0f172a;font-weight:600;cursor:pointer}
        .hd-notify small{display:block;font-weight:400;color:#64748b;margin-top:3px;font-size:10.5px;line-height:1.35}
        @media(max-width:560px){.hd-gate{grid-template-columns:1fr}.rw-3{grid-template-columns:1fr}}

        /* ═══════════ MANAGE HOLD, TOP TOAST, HELD SEATS, TIMELINE ═══════════ */
        #rwTopToast{position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:1200;width:min(440px,calc(100vw - 24px))}
        .rwt-card{display:flex;gap:12px;align-items:flex-start;background:#fff;border:1px solid #bbf7d0;border-radius:14px;padding:12px 14px;box-shadow:0 18px 40px -14px rgba(15,23,42,.35)}
        .rwt-ic{width:30px;height:30px;border-radius:50%;background:#16a34a;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .rwt-ic .mi{font-size:18px;color:#fff}
        .rwt-t{font-size:13px;font-weight:700;color:#0f172a}
        .rwt-b{font-size:11.5px;color:#475569;margin-top:2px;line-height:1.35}
        .rwt-x{border:0;background:none;font-size:20px;color:#94a3b8;cursor:pointer;line-height:1;padding:0 2px}
        .rw-seat.hd{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8;cursor:pointer}
        .rw-seat.hd .mi{font-size:13px;color:#2563eb}
        .rw-seat.hd small{font-size:9px}
        .rw-step .rw-dot.gd,.rw-step.now.warn .rw-dot.gd{background:#f59e0b;border:2px solid #f59e0b;box-shadow:0 0 0 4px rgba(245,158,11,.22);display:flex;align-items:center;justify-content:center;width:18px;height:18px;margin:-1px}
        .rw-step .rw-dot.gd .mi{font-size:14px;color:#fff;font-variation-settings:'FILL' 1}
        /* Renewals entrance motion: staggered fade-up, off for reduced-motion users */
        @keyframes rwUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
        @keyframes rwPop{0%{transform:scale(.92);opacity:0}70%{transform:scale(1.03)}100%{transform:none;opacity:1}}
        #page-renewal.rw-enter #rwKpis>*{animation:rwUp .4s cubic-bezier(.2,.7,.2,1) both}
        #page-renewal.rw-enter #rwKpis>*:nth-child(2){animation-delay:.05s}
        #page-renewal.rw-enter #rwKpis>*:nth-child(3){animation-delay:.1s}
        #page-renewal.rw-enter #rwKpis>*:nth-child(4){animation-delay:.15s}
        #page-renewal.rw-enter #rwQueue .rw-table tbody tr{animation:rwUp .38s cubic-bezier(.2,.7,.2,1) both}
        #page-renewal.rw-enter #rwQueue .rw-table tbody tr:nth-child(2){animation-delay:.04s}
        #page-renewal.rw-enter #rwQueue .rw-table tbody tr:nth-child(3){animation-delay:.08s}
        #page-renewal.rw-enter #rwQueue .rw-table tbody tr:nth-child(4){animation-delay:.12s}
        #page-renewal.rw-enter #rwQueue .rw-table tbody tr:nth-child(5){animation-delay:.16s}
        #page-renewal.rw-enter #rwQueue .rw-table tbody tr:nth-child(n+6){animation-delay:.2s}
        #page-renewal.rw-enter #rwLayout .rw-seat{animation:rwPop .35s ease both}
        #page-renewal.rw-enter #rwDetail{animation:rwUp .42s cubic-bezier(.2,.7,.2,1) .08s both}
        #page-renewal.rw-enter .rw-step.now .rw-dot{animation:rwPop .5s ease .25s both}
        @media (prefers-reduced-motion:reduce){#page-renewal *{animation:none!important}}
        /* Bell + floating notification dropdown */
        .nb-count{position:absolute;top:-6px;right:-6px;min-width:19px;height:19px;padding:0 5px;border-radius:999px;background:#ef4444;color:#fff;font-size:10.5px;font-weight:700;line-height:19px;text-align:center;box-shadow:0 0 0 2px #fff;font-variant-numeric:tabular-nums}
        #nbBell:hover{background:#f8fafc}
        .nbp{position:fixed;top:64px;right:16px;width:372px;max-width:calc(100vw - 24px);background:#fff;border:1px solid #e5e7eb;border-radius:14px;box-shadow:0 24px 48px -12px rgba(15,23,42,.28);z-index:1000;display:none;flex-direction:column;overflow:hidden;transform-origin:top right}
        .nbp.open{display:flex;animation:nbpIn .18s cubic-bezier(.2,.7,.2,1)}
        @keyframes nbpIn{from{opacity:0;transform:translateY(-6px) scale(.98)}to{opacity:1;transform:none}}
        .nbp-hd{display:flex;align-items:center;justify-content:space-between;padding:13px 14px 11px;border-bottom:1px solid #eef2f7}
        .nbp-t{font-size:14px;font-weight:700;color:#0f172a}
        .nbp-list{max-height:430px;overflow-y:auto;padding:8px;background:#f8fafc}
        .nbp-it{display:flex;gap:10px;padding:10px 12px;border:1px solid #e5e7eb;border-radius:0;background:#fff;cursor:pointer;box-shadow:inset 3px 0 0 var(--nc,#cbd5e1);margin-bottom:6px}
        .nbp-it:last-child{margin-bottom:0}
        .nbp-it:hover{background:#f8fafc}
        .nbp-it.t-red{--nc:#ef4444}.nbp-it.t-amber{--nc:#f59e0b}.nbp-it.t-blue{--nc:#3b82f6}.nbp-it.t-purple{--nc:#8b5cf6}
        .nbp-ic{width:28px;height:28px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;background:var(--nb,#f1f5f9);color:var(--nf,#475569)}
        .nbp-ic .mi{font-size:16px}
        .t-red .nbp-ic,.nbp-it.t-red .nbp-ic{--nb:#fee2e2;--nf:#dc2626}.nbp-it.t-amber .nbp-ic{--nb:#fef3c7;--nf:#d97706}.nbp-it.t-blue .nbp-ic{--nb:#dbeafe;--nf:#2563eb}.nbp-it.t-purple .nbp-ic{--nb:#ede9fe;--nf:#7c3aed}
        .nbp-b{min-width:0;flex:1}
        .nbp-tag{font-size:10.5px;font-weight:600;color:var(--nf,#475569)}
        .nbp-it.t-red .nbp-tag{color:#b91c1c}.nbp-it.t-amber .nbp-tag{color:#b45309}.nbp-it.t-blue .nbp-tag{color:#1d4ed8}.nbp-it.t-purple .nbp-tag{color:#6d28d9}
        .nbp-n{font-size:12.5px;font-weight:700;color:#0f172a;line-height:1.35;margin-top:1px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .nbp-m{font-size:11px;color:#64748b;margin-top:2px;line-height:1.35}
        .nbp-empty{padding:26px 12px;text-align:center;color:#64748b;font-size:12px}
        .nbp-ft{border-top:1px solid #eef2f7;padding:8px;background:#fafbfc}
        .nbp-all{width:100%;height:36px;border:0;border-radius:9px;background:#fff;border:1px solid #e2e8f0;color:#1d4ed8;font-size:12.5px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:4px}
        .nbp-all .mi{font-size:16px}
        .nbp-all:hover{background:#eff6ff}
        .nbp-dot{width:7px;height:7px;border-radius:50%;background:var(--nc,#cbd5e1);margin-top:5px;flex-shrink:0}
        .nbp-it.read{background:#f8fafc;box-shadow:inset 3px 0 0 #cbd5e1}
        .nbp-it.read .nbp-ic{--nb:#f1f5f9;--nf:#94a3b8}
        .nbp-it.read .nbp-tag{color:#94a3b8}
        .nbp-it.read .nbp-n{color:#64748b;font-weight:600}
        .nbp-it.read .nbp-m{color:#94a3b8}
        .nbp-it.read .nbp-dot{background:transparent;box-shadow:none}
        .nbp-it:not(.read) .nbp-n{font-weight:700}
        @media (max-width:640px){.nbp{top:58px;right:12px}}
        /* Notifications & Reminders */
        .nr-wrap{max-width:720px;margin:0;background:#fff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.04)}
        .nr-hd{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:14px 16px 0}
        .nr-title{font-size:15px;font-weight:700;color:#0f172a}
        .nr-act{font-size:11px;font-weight:600;color:#b91c1c;background:#fee2e2;border-radius:999px;padding:3px 9px}
        .nr-grow{flex:1}
        .nr-link{border:0;background:none;color:#2563eb;font-size:12px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:3px;padding:4px 2px}
        .nr-link .mi{font-size:15px}
        .nr-gear{width:28px;height:28px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center}
        .nr-gear .mi{font-size:16px}
        .nr-tabs{display:flex;gap:18px;padding:12px 16px 0;border-bottom:1px solid #e5e7eb;overflow-x:auto;scrollbar-width:none}
        .nr-tab{border:0;background:none;padding:0 0 10px;font-size:12px;font-weight:600;color:#64748b;cursor:pointer;white-space:nowrap;border-bottom:2px solid transparent;margin-bottom:-1px}
        .nr-tab.on{color:#1d4ed8;border-bottom-color:#2563eb}
        .nr-list{padding:12px 16px;display:flex;flex-direction:column;gap:10px;max-height:640px;overflow-y:auto}
        .nr-card{display:flex;gap:12px;padding:12px 14px;border:1px solid #e5e7eb;border-radius:0;box-shadow:inset 3px 0 0 var(--nc,#cbd5e1);background:#fff;animation:rwUp .35s cubic-bezier(.2,.7,.2,1) both}
        .nr-card:nth-child(2){animation-delay:.04s}.nr-card:nth-child(3){animation-delay:.08s}.nr-card:nth-child(4){animation-delay:.12s}.nr-card:nth-child(n+5){animation-delay:.16s}
        .nr-card.t-red{--nc:#ef4444}.nr-card.t-amber{--nc:#f59e0b}.nr-card.t-blue{--nc:#3b82f6}.nr-card.t-purple{--nc:#8b5cf6}
        .nr-ic{width:30px;height:30px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;background:var(--nb,#f1f5f9);color:var(--nf,#475569);margin-top:1px}
        .nr-ic .mi{font-size:17px}
        .t-red .nr-ic{--nb:#fee2e2;--nf:#dc2626}.t-amber .nr-ic{--nb:#fef3c7;--nf:#d97706}.t-blue .nr-ic{--nb:#dbeafe;--nf:#2563eb}.t-purple .nr-ic{--nb:#ede9fe;--nf:#7c3aed}
        .nr-body{min-width:0;flex:1;display:flex;flex-direction:column;gap:3px}
        .nr-tag{align-self:flex-start;font-size:10.5px;font-weight:600;border-radius:999px;padding:2px 8px;background:var(--nb,#f1f5f9);color:var(--nf,#475569)}
        .t-red .nr-tag{--nb:#fee2e2;--nf:#b91c1c}.t-amber .nr-tag{--nb:#fef3c7;--nf:#b45309}.t-blue .nr-tag{--nb:#dbeafe;--nf:#1d4ed8}.t-purple .nr-tag{--nb:#ede9fe;--nf:#6d28d9}
        .nr-t{font-size:13px;font-weight:700;color:#0f172a;line-height:1.35}
        .nr-m{font-size:11.5px;color:#64748b;line-height:1.4}
        .nr-acts{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
        .nr-btn{display:inline-flex;align-items:center;gap:5px;height:28px;padding:0 10px;border-radius:7px;border:1px solid #d1d5db;background:#fff;color:#334155;font-size:11.5px;font-weight:600;cursor:pointer}
        .nr-btn .mi{font-size:14px;color:#64748b}
        .nr-btn:hover{background:#f8fafc}
        .nr-empty{padding:28px 12px;text-align:center;color:#64748b;font-size:12.5px;display:flex;flex-direction:column;align-items:center;gap:6px}
        .nr-empty .mi{font-size:28px;color:#16a34a}
        .nr-ft{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:11px 16px;border-top:1px solid #e5e7eb;background:#fafbfc}
        .nr-live{display:inline-flex;align-items:center;gap:7px;font-size:11.5px;color:#475569}
        .nr-dot{width:7px;height:7px;border-radius:50%;background:#16a34a;box-shadow:0 0 0 3px #dcfce7;animation:nrPulse 2s ease-in-out infinite}
        @keyframes nrPulse{50%{box-shadow:0 0 0 5px rgba(22,163,74,.08)}}
        @media (prefers-reduced-motion:reduce){.nr-card,.nr-dot{animation:none!important}}
        .rw-step .rw-dot.ck,.rw-step.now.warn .rw-dot.ck,.rw-step.done .rw-dot.ck{background:var(--dk,#16a34a);border-color:var(--dk,#16a34a);box-shadow:0 0 0 4px var(--dr,rgba(22,163,74,.2));display:flex;align-items:center;justify-content:center;width:18px;height:18px;margin:-1px}
        .rw-step .rw-dot.ck .mi{font-size:14px;color:#fff;font-variation-settings:'FILL' 1}

        /* Hold & Reminder Rules page */
        #page-holdrules{max-width:1180px}
        .hr-top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px}
        .hr-title{font-size:20px;font-weight:700;color:#0f172a;letter-spacing:-.01em}
        .hr-sub{font-size:12px;color:#64748b;margin-top:3px}
        .hr-acts{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
        .hr-btn{height:34px;padding:0 12px;border-radius:9px;border:1px solid #e2e8f0;background:#fff;color:#334155;font-size:12px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
        .hr-btn .mi{font-size:16px;color:#64748b}
        .hr-btn:hover{background:#f8fafc}
        .hr-btn.pri{background:#2563eb;border-color:#2563eb;color:#fff}
        .hr-btn.pri .mi{color:#fff}
        .hr-btn:disabled{opacity:.5;cursor:default}
        .hr-bell{position:relative;width:34px;height:34px;border-radius:9px;border:1px solid #e2e8f0;background:#fff;color:#334155;cursor:pointer;display:flex;align-items:center;justify-content:center}
        .hr-bell .mi{font-size:19px}
        .hr-bell b{position:absolute;top:-5px;right:-5px;min-width:17px;height:17px;padding:0 4px;border-radius:999px;background:#ef4444;color:#fff;font-size:9.5px;line-height:17px;text-align:center;box-shadow:0 0 0 2px #fff}
        .hr-tabs{display:flex;gap:4px;border-bottom:1px solid #e5e7eb;margin-bottom:14px;overflow-x:auto;scrollbar-width:none}
        .hr-tab{border:0;background:none;padding:9px 12px 11px;font-size:12.5px;font-weight:600;color:#64748b;cursor:pointer;white-space:nowrap;border-bottom:2px solid transparent;margin-bottom:-1px}
        .hr-tab.on{color:#1d4ed8;border-bottom-color:#2563eb}
        .hr-tab:hover:not(.on){color:#334155}
        .hr-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:16px 18px;box-shadow:0 1px 2px rgba(15,23,42,.04);min-width:0}
        .hr-ch{display:flex;align-items:center;gap:10px;margin-bottom:6px}
        .hr-ci{width:30px;height:30px;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:var(--ib,#eff6ff);color:var(--ic,#2563eb)}
        .hr-ci .mi{font-size:17px}
        .hr-ct{font-size:14px;font-weight:700;color:#0f172a}
        .hr-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:12px 0;border-bottom:1px dashed #e5e7eb}
        .hr-row:last-child{border-bottom:0;padding-bottom:0}
        .hr-rl{min-width:0;flex:1}
        .hr-rt{font-size:12.5px;font-weight:600;color:#0f172a}
        .hr-rh{font-size:11px;color:#64748b;margin-top:2px;line-height:1.35}
        .hr-rc{display:flex;align-items:center;gap:6px;flex-shrink:0;flex-wrap:wrap;justify-content:flex-end}
        .hr-sw{width:40px;height:22px;border-radius:999px;border:0;background:#cbd5e1;position:relative;cursor:pointer;transition:background .2s;padding:0}
        .hr-sw span{position:absolute;top:2px;left:2px;width:18px;height:18px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(15,23,42,.25);transition:transform .2s}
        .hr-sw.on{background:#2563eb}
        .hr-sw.on span{transform:translateX(18px)}
        .hr-step{display:inline-flex;align-items:center;border:1px solid #e2e8f0;border-radius:9px;overflow:hidden;background:#fff}
        .hr-step button{width:30px;height:30px;border:0;background:#f8fafc;color:#334155;font-size:16px;cursor:pointer}
        .hr-step button:hover{background:#eef2f7}
        .hr-step span{min-width:72px;text-align:center;font-size:12px;font-weight:600;color:#0f172a;padding:0 6px}
        .hr-seg{display:inline-flex;border:1px solid #e2e8f0;border-radius:9px;overflow:hidden;background:#fff}
        .hr-seg button{border:0;background:#fff;padding:0 10px;height:30px;font-size:11.5px;font-weight:600;color:#475569;cursor:pointer;white-space:nowrap}
        .hr-seg button+button{border-left:1px solid #e2e8f0}
        .hr-seg button.on{background:#2563eb;color:#fff}
        .hr-sel,.hr-time{height:32px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;font-size:12px;color:#0f172a;padding:0 8px;max-width:100%}
        .hr-sel{max-width:250px;min-width:0}
        .hr-time{width:138px}
        .hr-chip{font-size:10.5px;font-weight:600;padding:3px 8px;border-radius:999px;background:#f1f5f9;color:#475569}
        .hr-chip.wa{background:#dcfce7;color:#15803d}.hr-chip.gt{background:#fef3c7;color:#b45309}.hr-chip.sms{background:#dbeafe;color:#1d4ed8}.hr-chip.bell{background:#fee2e2;color:#b91c1c}.hr-chip.pt{background:#f1f5f9;color:#475569}
        .hr-sched{font-size:11.5px;color:#334155;white-space:nowrap}
        .hr-pv{margin-bottom:14px}
        .hr-pv-hd{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px}
        .hr-pv-t{font-size:14px;font-weight:700;color:#0f172a}
        .hr-pv-s{font-size:11.5px;color:#64748b;margin-top:2px}
        .hr-tl{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));align-items:start}
        .hr-tn{position:relative;padding-right:14px;min-width:0}
        .hr-tn:not(:last-child)::after{content:'';position:absolute;top:6px;left:14px;right:0;height:2px;background:var(--c);opacity:.85;z-index:0}
        .hr-tn.dashL:not(:last-child)::after{background:none;border-top:2px dashed #cbd5e1;height:0;opacity:1}
        .hr-tn-r{display:flex;align-items:center;gap:8px}
        .hr-dot{width:14px;height:14px;border-radius:50%;background:var(--c);flex-shrink:0;position:relative;z-index:1;box-shadow:0 0 0 3px #fff}
        .hr-dot.empty{background:#fff;border:2px dashed #cbd5e1}
        .hr-tn-n{font-size:12px;font-weight:700;color:var(--c);line-height:1.25;margin-top:9px}
        .hr-tn.dashL .hr-tn-n{color:#94a3b8}
        .hr-tn-d{font-size:11px;color:#334155;margin-top:6px;font-weight:600}
        .hr-tn-s{font-size:10.5px;color:#64748b;margin-top:2px;line-height:1.35}
        .hr-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:14px;align-items:start}
        .hr-col{display:flex;flex-direction:column;gap:14px;min-width:0}
        .hr-foot{position:sticky;bottom:0;margin-top:14px;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:10px 14px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;box-shadow:0 -6px 18px -12px rgba(15,23,42,.25);z-index:5}
        .hr-fs{font-size:11.5px;color:#475569;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
        .hr-fd{width:8px;height:8px;border-radius:50%;background:#f59e0b;box-shadow:0 0 0 3px #fef3c7}
        .hr-fd.ok{background:#16a34a;box-shadow:0 0 0 3px #dcfce7}
        .hr-fs b{color:#0f172a}
        .hr-fa{display:flex;gap:8px}
        @media (max-width:900px){.hr-grid{grid-template-columns:minmax(0,1fr)}}
        @media (max-width:640px){
            .hr-tl{grid-template-columns:minmax(0,1fr);gap:14px}
            .hr-tn:not(:last-child)::after{top:14px;left:6px;right:auto;bottom:-16px;width:2px;height:auto}
            .hr-tn.dashL:not(:last-child)::after{border-top:0;border-left:2px dashed #cbd5e1;width:0}
            .hr-row{flex-direction:column;align-items:flex-start;gap:8px}
            .hr-rc{justify-content:flex-start}
            .hr-fa{width:100%}.hr-fa .hr-btn{flex:1;justify-content:center}
            .hr-title{font-size:18px}
        }
        /* Renewal detail panel (reference layout) */
        .rd{display:flex;flex-direction:column;gap:14px}
        .rd-hd{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
        .rd-title{font-size:15px;font-weight:700;color:#0f172a}
        .rd-pill{font-size:11px;font-weight:600;padding:4px 10px;border-radius:999px;white-space:nowrap;background:#f1f5f9;color:#475569}
        .rd-pill.b{background:#2563eb;color:#fff}.rd-pill.g{background:#dcfce7;color:#15803d}.rd-pill.y{background:#fef3c7;color:#b45309}.rd-pill.r{background:#fee2e2;color:#b91c1c}
        .rd-card{border:1px solid #e5e7eb;border-radius:12px;padding:12px;background:#fff}
        .rd-stu{display:flex;gap:12px;align-items:center}
        .rd-av{width:48px!important;height:48px!important;font-size:15px!important;flex-shrink:0}
        .rd-stu-nm{font-size:14px;font-weight:700;color:#0f172a}
        .rd-stu-sub{font-size:11.5px;color:#64748b;margin-top:2px}
        .rd-sec{font-size:12.5px;font-weight:700;color:#0f172a;margin-bottom:10px}
        .rd-tl{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0;padding-top:2px}
        .rd-node{position:relative;display:flex;flex-direction:column;align-items:center;text-align:center;min-width:0}
        .rd-node:not(:last-child)::after{content:'';position:absolute;top:11px;left:calc(50% + 14px);right:calc(-50% + 14px);height:2px;background:var(--seg,#cbd5e1);border-radius:2px}
        .rd-node.dash:not(:last-child)::after{background:none;border-top:2px dashed #cbd5e1;height:0}
        .rd-c{width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--c,#16a34a);color:#fff;position:relative;z-index:1;box-shadow:0 0 0 4px var(--r,transparent)}
        .rd-c .mi{font-size:13px;font-variation-settings:'FILL' 1}
        .rd-c.empty{background:#fff;border:2px dashed #cbd5e1;color:#cbd5e1}
        .rd-nt{font-size:11px;font-weight:700;margin-top:6px;line-height:1.25}
        .rd-nd{font-size:10px;color:#64748b;margin-top:3px;line-height:1.3;padding:0 2px}
        .rd-ext{background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;padding:6px 14px}
        .rd-row{display:flex;justify-content:space-between;gap:12px;font-size:12px;color:#475569;padding:8px 0;border-bottom:1px dashed #bfdbfe}
        .rd-row:last-child{border-bottom:0}
        .rd-row strong{color:#0f172a;font-weight:600;text-align:right}
        .rd-row em{font-style:normal;color:#2563eb;font-weight:600}
        .rd-gate{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}

        /* Release seat modal, seat view, vacant tile */
        .rl-md{max-width:500px;width:calc(100vw - 24px);padding:0;border-radius:16px;overflow:hidden;background:#fff}
        .rl-hd{display:flex;gap:12px;align-items:flex-start;padding:18px 20px 14px;border-bottom:1px solid #f1f5f9}
        .rl-ico{width:44px;height:44px;border-radius:50%;background:#fee2e2;color:#dc2626;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .rl-chip{display:inline-block;font-size:10px;font-weight:700;letter-spacing:.04em;color:#b91c1c;background:#fee2e2;border-radius:999px;padding:2px 8px;margin-bottom:6px}
        .rl-t{font-size:16px;font-weight:700;color:#0f172a}
        .rl-s{font-size:12px;color:#64748b;margin-top:3px}
        .rl-x{border:0;background:none;color:#94a3b8;cursor:pointer;padding:2px}
        .rl-stu .rw-av{width:38px;height:38px;font-size:12px;border:2px solid #fff;box-shadow:0 0 0 1px #fca5a5}
        .rl-tr td{background:#f0fdf4}
        .rl-tr.rl-moved td{background:#f1f5f9!important;color:#64748b}
        .rl-tr.rl-moved .rw-nm{color:#475569}
        .cf-md{max-width:500px;width:calc(100vw - 24px);padding:0;border-radius:16px;overflow:hidden;background:#fff}
        .cf-hd{display:flex;gap:12px;align-items:center;padding:18px 20px 14px;border-bottom:1px solid #f1f5f9}
        .cf-ico{width:44px;height:44px;border-radius:12px;background:#dcfce7;color:#16a34a;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .cf-chips{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px}
        .cf-chip{font-size:10px;font-weight:700;letter-spacing:.04em;color:#1d4ed8;background:#dbeafe;border-radius:999px;padding:2px 8px}
        .cf-chip.ok{color:#15803d;background:#dcfce7}
        .cf-t{font-size:14px;font-weight:700;color:#0f172a}
        .cf-s{font-size:12px;color:#64748b;margin-top:3px;line-height:1.4}
        .cf-x{border:0;background:none;color:#94a3b8;cursor:pointer;padding:2px}
        .cf-bd{padding:16px 20px;display:flex;flex-direction:column;gap:14px;max-height:72vh;overflow-y:auto}
        .cf-stu{background:#eff6ff;border:1px solid #dbeafe;border-radius:12px;padding:12px;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}
        .cf-stu .rw-av{width:38px;height:38px;font-size:12px;border:2px solid #fff;box-shadow:0 0 0 1px #93c5fd}
        .cf-kv{display:flex;gap:16px;align-items:center;flex-wrap:wrap}
        .cf-k{font-size:10.5px;color:#64748b}
        .cf-v{font-size:12.5px;font-weight:700;color:#0f172a;margin-top:2px}
        .cf-hold{font-size:11px;font-weight:600;padding:4px 10px;border-radius:999px;background:#dbeafe;color:#1d4ed8;white-space:nowrap}
        .cf-lbl{font-size:12px;font-weight:700;color:#0f172a;margin-bottom:6px}
        .cf-ancs{display:grid;grid-template-columns:1fr 1fr;gap:10px}
        .cf-anc{border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;background:#fff;cursor:pointer;display:flex;gap:10px;align-items:flex-start;text-align:left}
        .cf-anc.on{border-color:#2563eb;background:#f5f9ff}
        .cf-rd{width:16px;height:16px;border-radius:50%;border:2px solid #cbd5e1;flex-shrink:0;margin-top:2px;display:flex;align-items:center;justify-content:center}
        .cf-anc.on .cf-rd{border-color:#2563eb}
        .cf-anc.on .cf-rd::after{content:'';width:8px;height:8px;border-radius:50%;background:#2563eb}
        .cf-at{font-size:12.5px;font-weight:700;color:#0f172a;display:flex;align-items:center;gap:6px;flex-wrap:wrap}
        .cf-rec{font-size:10px;font-weight:600;padding:1px 7px;border-radius:999px;background:#dcfce7;color:#15803d}
        .cf-as{font-size:11.5px;color:#334155;margin-top:2px}
        .cf-an{font-size:11px;color:#64748b;margin-top:2px}
        .cf-sum{border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;background:#fff}
        .cf-sh{font-size:12.5px;font-weight:700;color:#0f172a;margin-bottom:8px}
        .cf-row{display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:12px;color:#475569;padding:6px 0;border-top:1px dashed #e2e8f0}
        .cf-row strong{color:#0f172a}
        .cf-late{display:flex;align-items:center;gap:6px}
        .cf-late input{width:64px;height:28px;border:1px solid #e2e8f0;border-radius:8px;padding:0 6px;font-size:12px;box-sizing:border-box;text-align:right}
        .cf-late em{font-style:normal;font-size:10.5px;color:#64748b}
        .cf-tot{display:flex;justify-content:space-between;align-items:center;border-top:1px solid #e2e8f0;margin-top:4px;padding-top:10px;font-size:13px;font-weight:700;color:#0f172a}
        .cf-tot strong{font-size:15px}
        .cf-modes{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
        .cf-mode{height:38px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;color:#334155;font-size:11.5px;white-space:nowrap;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:5px;padding:0 4px}
        .cf-mode .mi{font-size:15px}
        .cf-mode.on{background:#2563eb;border-color:#2563eb;color:#fff}
        .cf-two{display:grid;grid-template-columns:1fr 1fr;gap:10px}
        .cf-in{width:100%;height:38px;border:1px solid #e2e8f0;border-radius:10px;padding:0 10px;font-size:12.5px;box-sizing:border-box}
        .cf-ck{display:flex;gap:10px;align-items:center;font-size:12.5px;color:#0f172a;cursor:pointer}
        .cf-ck input{width:16px;height:16px;accent-color:#2563eb;flex-shrink:0}
        .cf-ft{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 20px;border-top:1px solid #f1f5f9;background:#fafbfc;flex-wrap:wrap}
        .cf-fr{display:flex;gap:8px}
        .cf-cancel,.cf-print{height:38px;padding:0 14px;border-radius:10px;border:1px solid #e2e8f0;background:#fff;color:#334155;font-weight:600;font-size:12.5px;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
        .cf-go{height:38px;padding:0 14px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-weight:700;font-size:12.5px;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
        .cf-print .mi,.cf-go .mi{font-size:15px}
        .cf-seg{display:inline-flex;border:1px solid #e2e8f0;border-radius:999px;padding:2px;background:#f8fafc}
        .cf-seg button{border:0;background:transparent;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:600;color:#475569;cursor:pointer;white-space:nowrap}
        .cf-seg button.on{background:#2563eb;color:#fff}
        .cf-res{border:1px solid #e2e8f0;border-radius:10px;max-height:170px;overflow:auto;margin-top:6px}
        .cf-res button{display:flex;width:100%;justify-content:space-between;gap:8px;padding:8px 10px;border:0;border-bottom:1px solid #f1f5f9;background:#fff;text-align:left;cursor:pointer;font-size:12px;color:#0f172a}
        .cf-res button:last-child{border-bottom:0}
        .cf-pick{border:1px solid #bfdbfe;background:#f5f9ff;border-radius:12px;padding:10px 12px;display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap}
        .cf-grid5{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:6px}
        .cf-grid5 .cf-mode{font-size:11px;padding:0 3px}
        .cf-trio{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px}
        .cf-empty{font-size:12px;color:#64748b;padding:10px 12px}
        .cf-ico.warn{background:#ffedd5;color:#ea580c}
        .cf-chip.bad{color:#b91c1c;background:#fee2e2}
        .cf-warn{display:flex;gap:10px;align-items:flex-start;background:#fefce8;border:1px solid #fde68a;border-radius:12px;padding:10px 12px;font-size:12px;color:#854d0e;line-height:1.45}
        .cf-warn .mi{color:#d97706;font-size:18px;flex-shrink:0}
        .cf-seatrow{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
        .cf-sel{height:34px;border:1px solid #e2e8f0;border-radius:10px;padding:0 8px;font-size:12px;background:#fff;min-width:150px}
        .cf-okchip{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:600;color:#15803d;background:#dcfce7;border-radius:999px;padding:4px 9px}
        .cf-okchip .mi{font-size:13px}
        .cf-map{margin-left:auto;border:0;background:none;color:#2563eb;font-size:11.5px;font-weight:600;cursor:pointer}
        .cf-hint{font-size:10.5px;color:#64748b;margin-top:4px}
        .cf-in[type=date]{appearance:none;-webkit-appearance:none}
        .cf-in:focus,.cf-sel:focus{outline:none;border-color:#93c5fd;box-shadow:0 0 0 3px rgba(59,130,246,.15)}
        .cf-kv3{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:10px}
        @media (max-width:560px){.cf-ancs,.cf-two{grid-template-columns:minmax(0,1fr)}.cf-modes{grid-template-columns:repeat(2,minmax(0,1fr))}}
        .rl-bd{padding:16px 20px;display:flex;flex-direction:column;gap:14px;max-height:70vh;overflow-y:auto}
        .rl-stu{background:#fff5f5;border:1px solid #fecaca;border-radius:12px;padding:12px}
        .rl-stu-top{display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap}
        .rl-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:12px}
        .rl-k{font-size:10.5px;color:#64748b}
        .rl-v{font-size:12.5px;font-weight:700;color:#0f172a;margin-top:2px}
        .rl-lbl{font-size:12px;font-weight:700;color:#0f172a;margin-bottom:6px}
        .rl-sel{width:100%;height:38px;border:1px solid #e2e8f0;border-radius:10px;padding:0 10px;font-size:12.5px;background:#fff;box-sizing:border-box}
        .rl-opts{display:grid;grid-template-columns:1fr 1fr;gap:10px}
        .rl-opt{border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;cursor:pointer;background:#fff;display:flex;gap:10px;align-items:flex-start;text-align:left}
        .rl-opt.on{border-color:#2563eb;background:#eff6ff}
        .rl-rd{width:16px;height:16px;border-radius:50%;border:2px solid #cbd5e1;flex-shrink:0;margin-top:1px;display:flex;align-items:center;justify-content:center}
        .rl-opt.on .rl-rd{border-color:#2563eb}
        .rl-opt.on .rl-rd::after{content:'';width:8px;height:8px;border-radius:50%;background:#2563eb}
        .rl-ot{font-size:12.5px;font-weight:700;color:#0f172a}
        .rl-od{font-size:11px;color:#64748b;margin-top:2px}
        .rl-in{width:100%;height:38px;border:1px solid #e2e8f0;border-radius:10px;padding:0 10px;font-size:12.5px;box-sizing:border-box}
        .rl-ck{display:flex;gap:10px;align-items:center;font-size:12.5px;color:#0f172a;cursor:pointer}
        .rl-ck input{width:16px;height:16px;accent-color:#2563eb;flex-shrink:0}
        .rl-warn{background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:10px 12px;font-size:11.5px;color:#92400e;display:flex;gap:8px;align-items:flex-start;line-height:1.4}
        .rl-ft{display:flex;justify-content:space-between;gap:10px;padding:12px 20px;border-top:1px solid #f1f5f9;background:#fafbfc}
        .rl-cancel{height:38px;padding:0 16px;border-radius:10px;border:1px solid #e2e8f0;background:#fff;color:#334155;font-weight:600;font-size:12.5px;cursor:pointer}
        .rl-go{height:38px;padding:0 14px;border-radius:10px;border:0;background:#dc2626;color:#fff;font-weight:700;font-size:12.5px;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
        .rl-go .mi{font-size:16px}
        .rl-pill{font-size:11px;font-weight:600;padding:3px 9px;border-radius:999px;background:#dbeafe;color:#1d4ed8;white-space:nowrap}
        .rl-pill.n{background:#f1f5f9;color:#475569}
        .rv-ready{display:flex;gap:12px;align-items:flex-start;background:#f0fdfa;border:1px solid #99f6e4;border-radius:12px;padding:12px}
        .rv-ri{width:36px;height:36px;border-radius:10px;background:#ccfbf1;color:#0f766e;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .rv-rt{font-size:13px;font-weight:700;color:#0f172a}
        .rv-rs{font-size:11.5px;color:#475569;margin-top:2px;line-height:1.4}
        .rv-link{border:0;background:none;color:#2563eb;font-size:12px;font-weight:600;cursor:pointer;padding:4px}
        .rw-seat.vac.rel{border-style:dashed;border-color:#99f6e4;background:#f0fdfa;color:#0f766e;cursor:pointer}
        .rw-seat.vac.rel .mi{font-size:15px;color:#0d9488}
        .rw-seat.vac.rel small{color:#0d9488}
        .rw-btn:disabled{opacity:.45;cursor:not-allowed}
        @media (max-width:560px){.rl-grid{grid-template-columns:minmax(0,1fr)}.rl-opts{grid-template-columns:minmax(0,1fr)}}
        .rw-step.now.hold .rw-dot{background:#2563eb;border-color:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.18)}
        .rw-legend i.hd{background:#2563eb}
        .mg-hist{border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;background:#f8fafc;display:flex;flex-direction:column;max-height:228px;overflow-y:auto;scrollbar-width:thin}
        .mg-h{display:flex;gap:10px;align-items:flex-start;position:relative;padding-bottom:12px}
        .mg-h:last-child{padding-bottom:2px}
        .mg-h:not(:last-child)::before{content:'';position:absolute;left:3.5px;top:9px;bottom:-5px;width:2px;background:#bfdbfe;border-radius:2px}
        .mg-dot{width:9px;height:9px;border-radius:50%;background:#2563eb;margin-top:5px;flex-shrink:0;box-shadow:0 0 0 3px #dbeafe}
        .mg-ht{font-size:11.5px;font-weight:700;color:#0f172a}
        .mg-hd{font-size:11px;color:#334155;margin-top:2px}
        .mg-hg{font-size:10.5px;color:#64748b;margin-top:2px}
        .rw-table tr.row.hd td:first-child{box-shadow:inset 3px 0 0 #2563eb}
        #mManage .mf{align-items:flex-start}

        /* ═══════════ DASHBOARD TOP SECTION (reference design) ═══════════ */
        #dashStats{gap:14px!important}
        .dx-card{display:flex;align-items:center;gap:14px;background:#fff;border:1px solid var(--br);border-radius:16px;padding:16px 18px;box-shadow:var(--sh);min-width:0}
        .dx-ic{width:50px;height:50px;border-radius:14px;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 6px 14px -6px rgba(15,23,42,.35)}
        .dx-ic .mi{color:#fff;font-size:24px}
        .dx-main{flex:1;min-width:0;display:flex;flex-direction:column;gap:4px}
        .dx-top{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
        .dx-lb{font-size:12.5px;font-weight:600;color:var(--tx2);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0}
        .dx-pill{font-size:10.5px;font-weight:600;padding:3px 8px;border-radius:999px;white-space:nowrap;flex-shrink:0}
        .dx-good{background:#e8f8ee;color:#15803d}
        .dx-bad{background:#fdecec;color:#b91c1c}
        .dx-warn{background:#fff6dc;color:#a16207}
        .dx-vi{background:#f1ebff;color:#6d28d9}
        .dx-val{font-size:24px;font-weight:800;color:var(--tx);line-height:1.15;letter-spacing:-.01em;font-family:var(--fd)}
        .dx-val small{font-size:13px;font-weight:600;color:var(--tx3);letter-spacing:0}
        .dx-bar{height:6px;border-radius:99px;background:#eef2fb;overflow:hidden;margin:2px 0}
        .dx-bar span{display:block;height:100%;border-radius:99px}
        .dx-sub{font-size:11.5px;color:var(--tx3);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .dx-row{display:grid;grid-template-columns:minmax(0,.9fr) minmax(0,1.25fr) minmax(0,1.5fr);gap:14px;margin-top:2px}
        .dx-panel{background:#fff;border:1px solid var(--br);border-radius:16px;padding:16px 18px;box-shadow:var(--sh);min-width:0;display:flex;flex-direction:column}
        .dx-ph{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;flex-wrap:wrap}
        .dx-pt{font-size:11px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;color:var(--tx2)}
        .dx-donut-wrap{position:relative;width:170px;height:170px;margin:6px auto 4px}
        .dx-donut{width:100%;height:100%}
        .dx-donut-c{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;pointer-events:none}
        .dx-donut-n{font-size:24px;font-weight:800;color:var(--tx);line-height:1}
        .dx-donut-s{font-size:10.5px;color:var(--tx3);margin-top:3px}
        .dx-legend{display:flex;justify-content:space-around;gap:8px;margin-top:auto;padding-top:10px}
        .dx-legend>div{display:flex;flex-direction:column;align-items:center;gap:2px;font-size:11.5px;color:var(--tx2);font-weight:500}
        .dx-legend b{font-size:14px;color:var(--tx);font-weight:800}
        .dx-legend em{font-style:normal;font-size:10px;font-weight:700;color:var(--tx3)}
        .dx-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:5px;vertical-align:middle}
        .dx-chart{position:relative;width:100%;height:230px;flex:1}
        @media (max-width:1100px){ .dx-row{grid-template-columns:1fr 1fr} .dx-row>.dx-panel:first-child{grid-column:1/-1} .dx-row>.dx-panel:first-child .dx-donut-wrap{width:150px;height:150px} }
        @media (max-width:640px){
            .dx-card{padding:12px;gap:10px;border-radius:14px}
            .dx-ic{width:40px;height:40px;border-radius:12px}
            .dx-ic .mi{font-size:20px}
            .dx-lb{font-size:11px}
            .dx-val{font-size:19px}
            .dx-val small{font-size:11px}
            .dx-pill{font-size:9.5px;padding:2px 6px}
            .dx-sub{font-size:10px;white-space:normal}
            .dx-row{grid-template-columns:1fr!important}
            .dx-panel{padding:14px}
            .dx-chart{height:210px}
        }

        /* ── Global loading bar ── */
        #gBar{position:fixed;top:0;left:0;height:3px;width:0;background:linear-gradient(90deg,#2563eb,#22c55e,#2563eb);background-size:200% 100%;z-index:10000;pointer-events:none;opacity:0;transition:width .4s ease,opacity .3s ease}
        #gBar.on{opacity:1;width:70%;animation:gbarShine 1.1s linear infinite}
        #gBar.done{width:100%;animation:none}
        @keyframes gbarShine{0%{background-position:200% 0}100%{background-position:-200% 0}}
        /* ── Shared pagination (10 per page) ── */
        .pg-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:10px 4px 2px;font-size:11.5px;color:#64748b}
        .pg-bar .pg-info{white-space:nowrap}
        .pg-bar .pg-btns{display:flex;gap:4px;flex-wrap:wrap}
        .pg-bar button{min-width:28px;height:28px;padding:0 8px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#334155;cursor:pointer;font:600 11.5px Inter,sans-serif;transition:background .12s,border-color .12s}
        .pg-bar button:hover:not(:disabled){background:#f1f5f9;border-color:#cbd5e1}
        .pg-bar button:disabled{opacity:.4;cursor:default}
        .pg-bar button.on{background:#2563eb;border-color:#2563eb;color:#fff}
        /* ── Skeleton shimmer ── */
        .sk{background:linear-gradient(90deg,#eef2f7 25%,#f8fafc 50%,#eef2f7 75%);background-size:200% 100%;animation:skShine 1.2s ease-in-out infinite;border-radius:8px;height:14px}
        @keyframes skShine{0%{background-position:200% 0}100%{background-position:-200% 0}}
        /* Queue, Released log and Gate tables paginate instead of scrolling */
        #rwQueue .rw-table-wrap{max-height:none;overflow-y:visible}
        #rwGate .rw-table-wrap{max-height:none}
        @media(max-width:640px){.pg-bar{justify-content:center;text-align:center}.pg-bar .pg-info{width:100%}}
        @media(max-width:760px){.seat-split{grid-template-columns:minmax(0,1fr)!important}.seat-split>*{min-width:0}}
        @media(max-width:640px){.page .grid>*{min-width:0}}
        @media(max-width:640px){.grid4{grid-template-columns:repeat(2,minmax(0,1fr))!important}}

        /* ── Allocate modal: inputs, selectors, cycle row ── */
        .cf-trio{grid-template-columns:repeat(2,minmax(0,1fr))}
        .cf-in[type=date],.cf-in,.cf-sel,.cf-late input{border:1px solid #cbd5e1;background:#fff;color:#0f172a;border-radius:10px;height:38px;box-sizing:border-box;padding:0 10px;font-size:12.5px;font-family:inherit}
        .cf-in[type=date]{padding-right:8px;color-scheme:light}
        .cf-cycle{margin-top:12px}
        .cf-cyc-val{display:flex;align-items:center;height:38px;padding:0 12px;border:1px solid #dbeafe;background:#f0f7ff;color:#1e3a8a;border-radius:10px;font-size:12.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;box-sizing:border-box}
        .cf-modes{grid-template-columns:repeat(auto-fit,minmax(104px,1fr))}
        .cf-mode{white-space:normal;line-height:1.15;min-height:38px;height:auto;padding:6px 6px}
        .cf-mode.on{background:#eff6ff;border-color:#2563eb;color:#1d4ed8;box-shadow:inset 0 0 0 1px #2563eb}
        .cf-seg button.on{background:#eff6ff;color:#1d4ed8;box-shadow:inset 0 0 0 1px #93c5fd}
        .cf-seg{border-color:#cbd5e1}
        .cf-chip{border:1px solid #bfdbfe}
        .cf-chip.ok{border-color:#bbf7d0}
        .cf-chip.bad{border-color:#fecaca}

        /* ── Seat lifecycle timeline (image-31) ── */
        .rd-tl{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0;padding:6px 2px 0}
        .rd-node{position:relative;display:flex;flex-direction:column;align-items:center;text-align:center;min-width:0;padding:0 4px}
        .rd-node:not(:last-child)::after{content:'';position:absolute;top:16px;left:calc(50% + 20px);right:calc(-50% + 20px);height:3px;background:var(--seg,#cbd5e1);border-radius:3px;z-index:0}
        .rd-node.dash:not(:last-child)::after{background:repeating-linear-gradient(90deg,#cbd5e1 0 6px,transparent 6px 10px);height:2px;top:17px}
        .rd-c{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--c,#16a34a);color:#fff;position:relative;z-index:1;box-shadow:0 0 0 4px var(--r,transparent)}
        .rd-c .mi{font-size:16px;font-variation-settings:'FILL' 1}
        .rd-c.empty{background:#fff;border:2px dashed #cbd5e1;color:#cbd5e1;box-shadow:none}
        .rd-nt{font-size:12px;font-weight:700;margin-top:10px;line-height:1.25}
        .rd-nd{font-size:11px;color:#64748b;margin-top:3px;line-height:1.35;padding:0 2px}

        /* ── Release log drawer (image-32): right slide-over, 46% width ── */
        .ld-ov{position:fixed;inset:0;background:rgba(15,23,42,.38);z-index:950;display:none}
        .ld-ov.open{display:block;animation:ldFade .2s ease}
        .ld-panel{position:absolute;top:0;right:0;height:100%;width:46%;max-width:100%;background:#fff;box-shadow:-12px 0 40px rgba(15,23,42,.18);display:flex;flex-direction:column;animation:ldSlide .3s cubic-bezier(.2,.8,.2,1)}
        @keyframes ldSlide{from{transform:translateX(100%)}to{transform:translateX(0)}}
        @keyframes ldFade{from{opacity:0}to{opacity:1}}
        .ld-hd{padding:16px 20px 12px;border-bottom:1px solid #eef2f7}
        .ld-top{display:flex;align-items:center;gap:12px}
        .ld-ti{flex:1;min-width:0}
        .ld-ti h3{margin:0;font-size:16px;font-weight:700;color:#0f172a}
        .ld-ti p{margin:3px 0 0;font-size:11.5px;color:#64748b}
        .ld-chips{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:8px}
        .ld-tag{font-size:10.5px;font-weight:600;padding:3px 9px;border-radius:999px;border:1px solid;white-space:nowrap}
        .ld-tag.b{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe}
        .ld-tag.g{background:#f0fdf4;color:#15803d;border-color:#bbf7d0}
        .ld-tag.r{background:#fef2f2;color:#b91c1c;border-color:#fecaca}
        .ld-tag.y{background:#fffbeb;color:#b45309;border-color:#fde68a}
        .ld-tag.n{background:#f8fafc;color:#475569;border-color:#e2e8f0}
        .ld-ib{width:34px;height:34px;border-radius:10px;border:1px solid #e2e8f0;background:#fff;color:#475569;display:flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0}
        .ld-ib:hover{background:#f8fafc}
        .ld-x{font-size:20px;line-height:1}
        .ld-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;padding:14px 20px;border-bottom:1px solid #eef2f7}
        .ld-st{border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;background:#fff;min-width:0}
        .ld-st span{display:block;font-size:10.5px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .ld-st strong{display:block;font-size:17px;color:#0f172a;margin-top:3px}
        .ld-st.due strong{color:#dc2626}
        .ld-flt{display:flex;gap:6px;align-items:center;flex-wrap:wrap;padding:12px 20px;border-bottom:1px solid #eef2f7}
        .ld-f{font-size:11.5px;font-weight:600;padding:5px 11px;border-radius:999px;border:1px solid #e2e8f0;background:#fff;color:#475569;cursor:pointer}
        .ld-f.on{background:#eff6ff;color:#1d4ed8;border-color:#93c5fd}
        .ld-f em{font-style:normal;color:#94a3b8;margin-left:3px}
        .ld-range{margin-left:auto;font-size:11.5px;padding:5px 8px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#334155;width:auto}
        .ld-body{flex:1;overflow-y:auto;padding:16px 20px}
        .ld-row{display:flex;gap:12px;position:relative;padding-bottom:14px}
        .ld-row:not(:last-child)::before{content:'';position:absolute;left:17px;top:38px;bottom:0;width:2px;background:#e2e8f0}
        .ld-ic{width:34px;height:34px;border-radius:50%;border:1.5px solid;display:flex;align-items:center;justify-content:center;flex-shrink:0;z-index:1;background:#fff}
        .ld-ic .mi{font-size:17px}
        .ld-card{flex:1;min-width:0;border:1px solid #e2e8f0;border-radius:12px;padding:11px 13px;background:#fff}
        .ld-card.hl{background:#fff5f5;border-color:#fecaca}
        .ld-ct{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}
        .ld-ct b{font-size:13px;color:#0f172a}
        .ld-ct span{font-size:11px;color:#64748b;white-space:nowrap}
        .ld-cc{display:flex;gap:5px;flex-wrap:wrap;margin:7px 0}
        .ld-cb{font-size:11.5px;color:#334155;line-height:1.45}
        .ld-cn{font-size:11px;color:#64748b;font-style:italic;margin-top:6px;padding-top:6px;border-top:1px dashed #e2e8f0}
        .ld-empty{text-align:center;color:#94a3b8;font-size:12px;padding:30px 10px}
        .ld-ft{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 20px;border-top:1px solid #eef2f7;background:#fafcff}
        .ld-imm{font-size:11px;color:#64748b;display:flex;align-items:center;gap:5px}
        .ld-fb{display:flex;gap:8px;flex-wrap:wrap}
        @media(max-width:760px){.ld-panel{width:100%}.ld-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.ld-range{margin-left:0}}

        /* ── Subscription page ── */
        .sub-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:14px}
        .sub-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px;min-width:0}
        .sub-card h4{margin:0 0 12px;font-size:13.5px;font-weight:700;color:#0f172a}
        .sub-m{margin-bottom:14px}
        .sub-ml{display:flex;justify-content:space-between;font-size:12px;color:#475569;margin-bottom:6px}
        .sub-ml strong{color:#0f172a}
        .sub-bar{height:8px;background:#eef2f7;border-radius:999px;overflow:hidden}
        .sub-bar i{display:block;height:100%;background:linear-gradient(90deg,#2563eb,#38bdf8);border-radius:999px}
        .sub-row{display:flex;justify-content:space-between;gap:10px;padding:9px 0;border-top:1px dashed #e2e8f0;font-size:12px;color:#475569}
        .sub-row strong{color:#0f172a}
        @media(max-width:760px){.sub-grid{grid-template-columns:minmax(0,1fr)}}
        .sub-tiers{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
        .sub-tier{position:relative;border:1px solid #e2e8f0;border-radius:12px;padding:16px;background:#fff;display:flex;flex-direction:column;min-width:0}
        .sub-tier.pop{border-color:#93c5fd;background:#f8fbff}
        .sub-pop{position:absolute;top:-9px;right:12px;font-size:10px;font-weight:700;padding:2px 8px;border-radius:999px;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe}
        .sub-tn{font-size:13px;font-weight:700;color:#0f172a}
        .sub-tp{font-size:20px;font-weight:800;color:#0f172a;margin:6px 0 8px}
        .sub-tp span{font-size:11px;font-weight:500;color:#64748b;margin-left:4px}
        .sub-tier ul{list-style:none;padding:0;margin:0 0 14px;flex:1}
        .sub-tier li{font-size:11.5px;color:#475569;padding:4px 0 4px 16px;position:relative}
        .sub-tier li::before{content:'✓';position:absolute;left:0;color:#16a34a;font-weight:700}
        .sub-up{height:34px;border-radius:9px;border:1px solid #cbd5e1;background:#fff;color:#1e293b;font:600 12px Inter,sans-serif;cursor:pointer}
        .sub-up:hover{background:#f8fafc}
        @media(max-width:760px){.sub-tiers{grid-template-columns:minmax(0,1fr)}}
</style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>

    <!-- ══ TAILWIND (Option B rebuild — preflight disabled so it never touches existing pages) ══ -->
    <link rel="stylesheet" href="assets/tailwind.css">
</head>
<body>
<!-- SIDEBAR (Tailwind rebuild) -->
<div class="sb-scrim" id="sbScrim" onclick="closeMobileNav()"></div>
<div class="sb fixed left-0 top-0 h-full w-64 bg-surface-container-low border-r border-outline-variant flex flex-col z-[200] shadow-sm">
    <div class="sb-collapse-btn" id="sbCollapseBtn" onclick="toggleSidebarCollapse()" title="Collapse sidebar"><span class="mi sm">chevron_left</span></div>
    <div class="px-md py-md border-b border-outline-variant">
        <div class="flex items-center gap-md sb-top-row">
            <div class="logo-row w-9 h-9 rounded-lg bg-primary-container flex items-center justify-center flex-shrink-0 shadow-sm" id="sidebar-logo-wrap">
                <span class="mi" style="color:#fff;font-size:20px" id="sidebar-logo-icon">auto_stories</span>
                <img id="sidebar-logo-img" src="" alt="" style="display:none;width:36px;height:36px;object-fit:contain;border-radius:8px">
            </div>
            <div class="sidebar-text-hide" style="flex:1;min-width:0">
                <div class="font-headline-md text-headline-md font-bold text-on-surface leading-tight truncate" id="sidebar-lib-name"><?= htmlspecialchars((int)$curBranch['is_primary'] === 1 ? 'OPTMS Tech' : $curBranch['name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="font-label-sm text-label-sm text-outline tracking-widest uppercase">ERP v6.0</div>
            </div>
        </div>
    </div>
    <?php if (count($branchList) > 1): ?>
    <div class="sidebar-text-hide px-md pt-sm">
        <div class="sb-br-lb">Branch</div>
        <?php
            $brPal = ['#60a5fa','#34d399','#fbbf24','#f472b6','#a78bfa','#f87171','#2dd4bf'];
            $brColorOf = fn($k) => $brPal[$k % count($brPal)];
            $brCurIdx = 0;
            foreach ($branchList as $bi => $bl) { if ((int)$bl['id'] === (int)$curBranch['id']) $brCurIdx = $bi; }
            $brCurColor = $brColorOf($brCurIdx);
            $brSub = function (array $bl): string {
                $addr = trim((string)($bl['address'] ?? ''));
                if ($addr !== '') return $addr;
                return ((int)($bl['is_primary'] ?? 0) === 1) ? 'Main branch' : 'Code ' . (string)($bl['code'] ?? '');
            };
            $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        ?>
        <?php if ($canSwitchBranch): ?>
        <div class="sb-br" id="sbBr">
            <button type="button" class="sb-br-card" aria-expanded="false" aria-controls="sbBrMenu" onclick="sbBrToggle()">
                <span class="sb-br-ic" style="--bc:<?= $brCurColor ?>"><span class="mi">account_balance</span><i class="sb-br-live"></i></span>
                <span class="sb-br-tx">
                    <span class="sb-br-nm"><?= $e($curBranch['name']) ?></span>
                    <span class="sb-br-sub"><?= $e($brSub($curBranch)) ?></span>
                </span>
                <span class="sb-br-chev mi">expand_more</span>
            </button>
            <div class="sb-br-menu" id="sbBrMenu" hidden>
                <div class="sb-br-hd">Your branches (<?= count($branchList) ?>)</div>
                <?php foreach ($branchList as $bi => $bl): $isCur = (int)$bl['id'] === (int)$curBranch['id']; $bc = $brColorOf($bi); ?>
                <form method="post" action="switch_branch" class="sb-br-row<?= $isCur ? ' on' : '' ?>">
                    <input type="hidden" name="csrf" value="<?= $e($_SESSION['branch_csrf']) ?>">
                    <input type="hidden" name="branch" value="<?= (int)$bl['id'] ?>">
                    <button type="submit" class="sb-br-opt">
                        <span class="sb-br-ic" style="--bc:<?= $bc ?>"><span class="mi">account_balance</span><i class="sb-br-live"></i></span>
                        <span class="sb-br-tx">
                            <span class="sb-br-nm"><?= $e($bl['name']) ?></span>
                            <span class="sb-br-sub"><?= $e($brSub($bl)) ?></span>
                        </span>
                        <span class="sb-br-tick mi"><?= $isCur ? 'check' : 'location_on' ?></span>
                    </button>
                </form>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="sb-br-card static">
            <span class="sb-br-ic" style="--bc:#60a5fa"><span class="mi">account_balance</span><i class="sb-br-live"></i></span>
            <span class="sb-br-tx">
                <span class="sb-br-nm"><?= $e($curBranch['name']) ?></span>
                <span class="sb-br-sub"><?= $e($brSub($curBranch)) ?></span>
            </span>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <nav class="sb-nav flex-1 overflow-y-auto px-xs py-sm">
        <div class="ns mb-md">
            <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium active" data-page="dashboard" data-label="Dashboard"><span class="ni-ic mi text-[18px]">dashboard</span> Dashboard</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="renewal" data-label="Renewals"><span class="ni-ic mi text-[18px]">autorenew</span> Renewals <span class="nbadge y ml-auto" id="b-renewal">0</span></div>
        </div>

        <div class="ns mb-md">
            <div class="grp" id="grp-students">
                <div class="grp-hd" data-label="Students" onclick="toggleGroup('grp-students','students',event)">
                    <span class="ni-ic mi text-[18px]">school</span> Students
                    <span class="mi sm chev sidebar-text-hide">expand_more</span>
                </div>
                <div class="sub">
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="students" data-label="All Students"><span class="ni-ic mi text-[18px]">list_alt</span> All Students</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="enroll" id="ni-enroll" data-label="Enroll Student"><span class="ni-ic mi text-[18px]">person_add</span> Enroll Student</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="archived" data-label="Archived"><span class="ni-ic mi text-[18px]">archive</span> Archived <span class="nbadge y ml-auto" id="b-archived" style="display:none">0</span></div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="seats" data-label="Seat Allocation"><span class="ni-ic mi text-[18px]">event_seat</span> Seat Allocation</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="attendance" data-label="Attendance"><span class="ni-ic mi text-[18px]">fact_check</span> Attendance <span class="nbadge ml-auto" id="b-absent">0</span></div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="biometric" data-label="Biometric"><span class="ni-ic mi text-[18px]">fingerprint</span> Biometric <span class="nbadge g ml-auto" id="b-bio" style="display:none">●</span></div>
                </div>
            </div>
        </div>

        <div class="ns mb-md">
            <div class="grp" id="grp-books">
                <div class="grp-hd" data-label="Books" onclick="toggleGroup('grp-books','books',event)">
                    <span class="ni-ic mi text-[18px]">menu_book</span> Books
                    <span class="mi sm chev sidebar-text-hide">expand_more</span>
                </div>
                <div class="sub">
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="books" data-label="Books Catalog"><span class="ni-ic mi text-[18px]">auto_stories</span> Books Catalog</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="transactions" data-label="Issue / Returns"><span class="ni-ic mi text-[18px]">sync_alt</span> Issue / Returns <span class="nbadge ml-auto" id="b-overdue">0</span></div>
                </div>
            </div>
        </div>

        <div class="ns mb-md">
            <div class="grp" id="grp-finance">
                <div class="grp-hd" data-label="Finance" onclick="toggleGroup('grp-finance','fees',event)">
                    <span class="ni-ic mi text-[18px]">payments</span> Finance
                    <span class="mi sm chev sidebar-text-hide">expand_more</span>
                </div>
                <div class="sub">
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="fees" data-label="Fee Only"><span class="ni-ic mi text-[18px]">payments</span> Fee Only <span class="nbadge ml-auto" id="b-fee">0</span></div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="invoices" data-label="Invoices"><span class="ni-ic mi text-[18px]">receipt_long</span> Invoices</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="expenses" data-label="Expenses"><span class="ni-ic mi text-[18px]">account_balance_wallet</span> Expenses</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="reports" data-label="Reports"><span class="ni-ic mi text-[18px]">bar_chart</span> Reports</div>
                </div>
            </div>
        </div>

        <div class="ns mb-md">
            <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="whatsapp" data-action-page="send_whatsapp" data-label="WhatsApp"><span class="ni-ic mi text-[18px]">chat</span> WhatsApp <span class="nbadge wa ml-auto">New</span></div>
        </div>

        <div class="ns mb-md">
            <div class="grp" id="grp-admin">
                <div class="grp-hd" data-label="Admin" onclick="toggleGroup('grp-admin','staff',event)">
                    <span class="ni-ic mi text-[18px]">admin_panel_settings</span> Admin
                    <span class="mi sm chev sidebar-text-hide">expand_more</span>
                </div>
                <div class="sub">
            <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="analytics" data-label="Analytics"><span class="ni-ic mi text-[18px]">insights</span> Analytics</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="staff" data-label="Staff &amp; Users"><span class="ni-ic mi text-[18px]">manage_accounts</span> Staff &amp; Users</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="staff_attendance" data-label="Staff Attendance"><span class="ni-ic mi text-[18px]">co_present</span> Staff Attendance</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="audit" data-label="Audit Log"><span class="ni-ic mi text-[18px]">history</span> Audit Log</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="notifications" data-label="Notifications"><span class="ni-ic mi text-[18px]">notifications</span> Notifications <span class="nbadge g ml-auto" id="b-notif">0</span></div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="holdrules" data-label="Hold &amp; Reminder Rules"><span class="ni-ic mi text-[18px]">rule_settings</span> Hold Rules</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="subscription" data-label="Subscription"><span class="ni-ic mi text-[18px]">card_membership</span> Subscription</div>
                    <div class="ni flex items-center gap-md px-sm py-xs rounded-lg cursor-pointer transition-soft text-on-surface-variant hover:bg-surface-container-high font-label-md text-label-md font-medium" data-page="settings" data-label="Settings"><span class="ni-ic mi text-[18px]">settings</span> Settings</div>
                </div>
            </div>
        </div>
    </nav>
    <div class="sb-foot p-sm border-t border-outline-variant">
        <div class="u-card flex items-center gap-xs p-xs bg-surface-container rounded-lg border border-outline-variant cursor-pointer" id="sbAvBtn" onclick="toggleAvatarMenu(event)" title="Account">
            <div class="u-av w-8 h-8 rounded-full bg-gradient-to-br from-primary to-tertiary flex items-center justify-center text-[11px] font-bold text-white flex-shrink-0" id="sidebarAv"><?= $staffInitials ?></div>
            <div class="sidebar-text-hide" style="flex:1;min-width:0">
                <div class="u-nm font-label-md text-label-md font-semibold text-on-surface truncate"><?= $staffName ?></div>
                <div class="u-rl font-label-sm text-label-sm text-outline truncate"><?= $staffRole ?></div>
            </div>
            <span class="sidebar-text-hide mi sm text-outline" style="flex-shrink:0">expand_more</span>
        </div>
    </div>
</div>

<!-- MAIN -->
<div class="main">
    <div id="gBar"></div>
    <div class="ld-ov" id="logDrawer" onclick="if(event.target===this)closeLogDrawer()"><aside class="ld-panel" id="ldPanel" role="dialog" aria-modal="true" aria-label="Seat allocation and release log"></aside></div>
    <div class="topbar sticky top-0 z-[100] bg-surface/95 backdrop-blur-md border-b border-outline-variant px-lg h-16 flex items-center gap-md">
        <button type="button" class="tb-menu" onclick="toggleMobileNav()" aria-label="Open menu"><span class="mi">menu</span></button>
        <div class="pg-title font-headline-md text-headline-md font-bold text-on-surface flex-1" id="topTitle">Dashboard</div>
        <span class="tb-hide tb-branch" title="Active branch"><span class="mi">store</span><?= htmlspecialchars($curBranch['name'], ENT_QUOTES, 'UTF-8') ?></span>
        <button type="button" class="cmd-bar" id="cmdOpen" onclick="openCmd()" title="Command bar">
            <span class="mi">search</span>
            <span class="cmd-txt">Search or run a command…</span>
            <span class="cmd-kbd" id="cmdKbd">Ctrl K</span>
        </button>
        <div class="flex items-center gap-sm">
            <div class="qa-wrap" id="qaWrap">
                <button type="button" class="qa-btn" id="qaBtn" onclick="toggleQuick(event)" aria-haspopup="menu" aria-expanded="false" title="Quick actions"><span class="mi">bolt</span></button>
                <div class="qa-menu" id="qaMenu" role="menu">
                    <div class="qa-hd">Quick actions</div>
                    <button type="button" role="menuitem" data-open="mEnroll"><span class="qa-ic" style="background:#eef3ff;color:#3d6ff0"><span class="mi">person_add</span></span><span>Enroll student</span></button>
                    <button type="button" role="menuitem" data-nav="whatsapp"><span class="qa-ic" style="background:#e9fbf1;color:#16a34a"><span class="mi">chat</span></span><span>WhatsApp messages</span></button>
                    <button type="button" role="menuitem" data-open="mAllocSeat"><span class="qa-ic" style="background:#f3f0ff;color:#7c3aed"><span class="mi">event_seat</span></span><span>Seat allocation</span></button>
                    <div class="qa-sep"></div>
                    <button type="button" role="menuitem" data-open="mCollectFee"><span class="qa-ic" style="background:#fff7ed;color:#ea580c"><span class="mi">payments</span></span><span>Collect fee</span></button>
                    <button type="button" role="menuitem" data-open="mIssueBook"><span class="qa-ic" style="background:#f0f9ff;color:#0284c7"><span class="mi">menu_book</span></span><span>Issue book</span></button>
                    <button type="button" role="menuitem" data-open="mExpense"><span class="qa-ic" style="background:#fff1f2;color:#dc2626"><span class="mi">receipt_long</span></span><span>Add expense</span></button>
                </div>
            </div>
            <button type="button" class="nb-btn" id="nbBell" aria-label="Notifications" aria-haspopup="dialog" onclick="toggleNbPanel(event)" style="position:relative;width:42px;height:42px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;background:#fff;border:1px solid #e2e8f0;color:#334155;cursor:pointer;transition:background .15s"><span class="mi" style="font-size:24px">notifications</span><span id="nbCount" class="nb-count" style="display:none">0</span></button>
            <div class="nbp" id="nbPanel" role="dialog" aria-label="Notifications">
                <div class="nbp-hd"><div class="nbp-t">Notifications</div><button type="button" class="nr-link" onclick="markAllRead()">Mark all read</button></div>
                <div class="nbp-list" id="nbList"></div>
                <div class="nbp-ft"><button type="button" class="nbp-all" onclick="openAllNotifs()">View all <span class="mi sm">arrow_forward</span></button></div>
            </div>
            <div class="tb-av-btn flex items-center gap-xs cursor-pointer flex-shrink-0" id="tbAvBtn" onclick="toggleAvatarMenu(event)" title="Account">
                <div class="w-9 h-9 rounded-full bg-gradient-to-br from-primary to-tertiary flex items-center justify-center text-[11px] font-bold text-white flex-shrink-0" id="tbAvImg"><?= $staffInitials ?></div>
                <div class="tb-hide" style="line-height:1.25;text-align:left">
                    <div style="font-size:12.5px;font-weight:700;color:var(--tx)"><?= $staffName ?></div>
                    <div style="font-size:10px;color:var(--tx3)"><?= $staffRole ?></div>
                </div>
                <span class="mi sm text-outline">expand_more</span>
            </div>
        </div>
    </div>
    <div class="content">
        <!-- DASHBOARD -->
        <div class="page active" id="page-dashboard">
            <!-- Greeting Header -->
            <div class="greet-hdr mb-gutter">
                <div>
                    <h1 id="greetHdrText" data-name="<?= explode(' ', $staffName)[0] ?>">Hello</h1>
                    <p id="greetHdrDate"></p>
                </div>
                <div class="gt-box">
                    <div class="gt-lbl">Collected Today</div>
                    <div class="gt-val" id="greetHdrToday">₹0</div>
                </div>
            </div>

            <!-- Alert Cards Row (dynamically filled by renderDash) -->
            <div class="mb-gutter" id="dashAlerts"></div>

            <!-- Stat Cards (dynamically filled by renderDash) -->
            <div class="grid grid-cols-4 gap-gutter mb-gutter" id="dashStats" style="grid-template-columns:repeat(4,1fr)"></div>

            <!-- Quick Actions -->
            <div class="grid grid-cols-8 gap-xs mb-gutter">
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" data-action="enroll_student" onclick="openM('mEnroll')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-primary-container/10 flex items-center justify-center"><span class="mi lg" style="color:var(--ac)">person_add</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">New<br>Enroll</div>
                </div>
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" data-action="collect_fee" onclick="openM('mCollectFee')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-tertiary/10 flex items-center justify-center"><span class="mi lg" style="color:var(--em)">payments</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">Collect<br>Fee</div>
                </div>
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" data-action="issue_book" onclick="openM('mIssueBook')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-[#fffbeb] flex items-center justify-center"><span class="mi lg" style="color:var(--gd)">upload</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">Issue<br>Book</div>
                </div>
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" data-action="return_book" onclick="openM('mReturnBook')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-[#faf5ff] flex items-center justify-center"><span class="mi lg" style="color:var(--vi)">download</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">Return<br>Book</div>
                </div>
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" onclick="navTo('seats')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-error-container/30 flex items-center justify-center"><span class="mi lg" style="color:var(--ro)">event_seat</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">Seat<br>Booking</div>
                </div>
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" onclick="navTo('attendance')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-[#f0f9ff] flex items-center justify-center"><span class="mi lg" style="color:var(--sk)">fact_check</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">Mark<br>Attend.</div>
                </div>
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" data-action="add_expense" onclick="openM('mExpense')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-[#fff7ed] flex items-center justify-center"><span class="mi lg" style="color:var(--or)">account_balance_wallet</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">Add<br>Expense</div>
                </div>
                <div class="flex flex-col items-center gap-xs p-md bg-surface border border-outline-variant rounded-xl cursor-pointer transition-soft hover:border-primary hover:shadow-md hover:-translate-y-0.5 text-center shadow-sm" onclick="navTo('whatsapp')">
                    <div class="w-[38px] h-[38px] rounded-lg bg-[#f0fdfa] flex items-center justify-center"><span class="mi lg" style="color:var(--wa2)">chat</span></div>
                    <div class="font-label-md text-label-md font-semibold text-on-surface-variant leading-tight">WhatsApp</div>
                </div>
            </div>

            <!-- ROW A: Live Activity + Revenue Split + Calendar -->
            <div class="grid grid-cols-3 gap-gutter mb-gutter" id="dashRowA">
                <div class="panel" style="margin-bottom:0;display:flex;flex-direction:column">
                    <div class="ph" style="padding:11px 16px">
                        <div class="pt" style="display:flex;align-items:center;gap:7px">
                            <span style="width:8px;height:8px;border-radius:50%;background:var(--em);display:inline-block;box-shadow:0 0 0 3px rgba(22,163,74,.2);animation:pulseDue 1.5s infinite"></span>
                            Live Activity
                        </div>
                        <span style="font-size:9.5px;color:var(--tx3);font-family:var(--fm)" id="liveActTime">Just now</span>
                    </div>
                    <div id="dashLiveAct" style="flex:1;overflow-y:auto;max-height:280px;padding:6px 0"></div>
                </div>

                <div class="panel" style="margin-bottom:0">
                    <div class="ph" style="padding:11px 16px"><div class="pt">Revenue Split</div><span style="font-size:9.5px;color:var(--tx3);font-family:var(--fm)">This Month</span></div>
                    <div class="dn-wrap" style="padding:14px 16px 10px">
                        <svg width="88" height="88" viewBox="0 0 88 88">
                            <circle cx="44" cy="44" r="34" fill="none" stroke="var(--sf2)" stroke-width="11"/>
                            <circle cx="44" cy="44" r="34" fill="none" stroke="var(--ac)"  stroke-width="11" id="donutArc1" stroke-dasharray="0 214" stroke-dashoffset="0" stroke-linecap="round" style="transform-origin:center;transform:rotate(-90deg);transition:stroke-dasharray .8s ease"/>
                            <circle cx="44" cy="44" r="34" fill="none" stroke="var(--gd)"  stroke-width="11" id="donutArc2" stroke-dasharray="0 214" stroke-dashoffset="0" stroke-linecap="round" style="transform-origin:center;transform:rotate(-90deg);transition:stroke-dasharray .8s ease .1s"/>
                            <circle cx="44" cy="44" r="34" fill="none" stroke="var(--ro)"  stroke-width="11" id="donutArc3" stroke-dasharray="0 214" stroke-dashoffset="0" stroke-linecap="round" style="transform-origin:center;transform:rotate(-90deg);transition:stroke-dasharray .8s ease .2s"/>
                            <circle cx="44" cy="44" r="34" fill="none" stroke="var(--em)"  stroke-width="11" id="donutArc4" stroke-dasharray="0 214" stroke-dashoffset="0" stroke-linecap="round" style="transform-origin:center;transform:rotate(-90deg);transition:stroke-dasharray .8s ease .3s"/>
                            <text x="44" y="41" text-anchor="middle" fill="var(--tx)" font-size="7.5" font-weight="700" font-family="Inter" id="donutC">₹0</text>
                            <text x="44" y="51" text-anchor="middle" fill="var(--tx3)" font-size="6" font-family="Inter" id="donutSub">collected</text>
                        </svg>
                        <div class="dn-leg" style="gap:8px">
                            <div class="dli"><div class="dld" style="background:var(--ac)"></div><span class="dll">Paid Full</span><span class="dlv" id="revPct1">0%</span></div>
                            <div class="dli"><div class="dld" style="background:var(--gd)"></div><span class="dll">Partial</span><span class="dlv" id="revPct2">0%</span></div>
                            <div class="dli"><div class="dld" style="background:var(--ro)"></div><span class="dll">Overdue</span><span class="dlv" id="revPct3">0%</span></div>
                            <div class="dli"><div class="dld" style="background:var(--em)"></div><span class="dll">Pending</span><span class="dlv" id="revPct4">0%</span></div>
                        </div>
                    </div>
                    <div style="padding:0 16px 14px">
                        <div style="font-size:9px;color:var(--tx3);font-family:var(--fm);letter-spacing:.8px;text-transform:uppercase;margin-bottom:6px">Weekly Collection</div>
                        <div style="display:flex;align-items:flex-end;gap:3px;height:48px" id="weekChart"></div>
                        <div style="display:flex;justify-content:space-between;font-size:9px;color:var(--tx3);font-family:var(--fm);margin-top:3px"><span>W1</span><span>W2</span><span>W3</span><span>W4</span></div>
                    </div>
                </div>

                <div class="panel" style="margin-bottom:0">
                    <div class="ph" style="padding:11px 16px">
                        <div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:4px">calendar_month</span><span id="calTitle"></span></div>
                        <div style="display:flex;gap:4px">
                            <button class="btn bg" style="font-size:11px;padding:3px 8px" id="calPrev">‹</button>
                            <button class="btn bg" style="font-size:11px;padding:3px 8px" id="calNext">›</button>
                        </div>
                    </div>
                    <div class="pb" style="padding:12px 14px">
                        <div class="mcal" id="miniCal"></div>
                        <div style="margin-top:10px;display:flex;flex-direction:column;gap:5px" id="calDueLegend"></div>
                    </div>
                </div>
            </div>

            <!-- ROW B: Batch Seat Availability (full width) -->
            <div class="mb-gutter">
                <div class="sec-hd" style="margin-bottom:10px">
                    <div><div class="sec-t">Batch Seat Availability</div><div class="sec-s">Live occupancy per batch</div></div>
                    <button class="btn bg" onclick="navTo('seats')" style="font-size:11px"><span class="mi sm">event_seat</span>Manage</button>
                </div>
                <div id="dashBatchCards" class="grid gap-xs"></div>
            </div>

            <!-- ROW C: Fee Overview + Expense Tracker (50/50) -->
            <div class="grid grid-cols-2 gap-gutter mb-gutter" id="dashRowC">
                <div>
                    <div class="sec-hd" style="margin-bottom:10px">
                        <div><div class="sec-t">Fee Overview</div><div class="sec-s">Current month collection status</div></div>
                        <button class="btn bg" onclick="navTo('fees')" style="font-size:11px">Details →</button>
                    </div>
                    <div id="dashFeeOv"></div>
                </div>
                <div>
                    <div class="sec-hd" style="margin-bottom:10px">
                        <div><div class="sec-t">Expense Tracker</div><div class="sec-s">Monthly outflows by category</div></div>
                        <button class="btn bg" onclick="openM('mExpense')" style="font-size:11px">+ Add</button>
                    </div>
                    <div class="panel" id="dashExpTracker"></div>
                </div>
            </div>

            <!-- ROW D: Recent Students Table -->
            <div class="mb-gutter">
                <div class="sec-hd" style="margin-bottom:10px">
                    <div><div class="sec-t">Recent Students & Fee Status</div></div>
                    <button class="btn bg" onclick="navTo('students')" style="font-size:11px">All →</button>
                </div>
                <div class="panel" style="margin-bottom:0">
                    <div class="tw" style="max-height:340px;overflow-y:auto"><table>
                            <thead><tr style="position:sticky;top:0;z-index:2"><th>Student</th><th>Batch</th><th>Seat</th><th>Fee</th><th>Paid</th><th>Balance</th><th>Status</th><th>Msg</th></tr></thead>
                            <tbody id="dashStuTable"></tbody>
                        </table></div>
                </div>
            </div>

        </div>
        <!-- STUDENTS -->
        <div class="page" id="page-students">
            <!-- Header -->
            <div class="flex items-center justify-between flex-wrap gap-xs mb-gutter">
                <div>
                    <h2 class="font-headline-md text-headline-md font-bold text-on-surface">All Students</h2>
                    <p class="font-label-md text-label-md text-on-surface-variant mt-xxs" id="stuCount2"></p>
                </div>
                <div class="flex items-center gap-xs flex-wrap">
                    <div class="srch-pill w-[240px]">
                        <span class="mi">search</span>
                        <input placeholder="Search student by name, ID or seat…" oninput="stuSrch(this.value)" id="stuSrchInp">
                    </div>
                    <div class="tabs" id="stuTabs">
                        <div class="tab active" onclick="stuFilt('all',this)">All</div>
                        <div class="tab" onclick="stuFilt('paid',this)">Paid</div>
                        <div class="tab" onclick="stuFilt('partial',this)">Partial</div>
                        <div class="tab" onclick="stuFilt('pending',this)">Pending</div>
                        <div class="tab" onclick="stuFilt('overdue',this)">Overdue</div>
                    </div>
                    <button class="btn bp" data-action="enroll_student" onclick="openM('mEnroll')"><span class="mi sm">person_add</span> Enroll</button>
                    <button class="btn bwa" onclick="navTo('whatsapp')" style="font-size:11px"><span class="mi sm">chat</span> Bulk Msg</button>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-surface border border-outline-variant rounded-xl shadow-sm overflow-hidden">
                <div class="tw"><table>
                    <thead><tr>
                        <th>Student</th><th>Batch</th><th>Seat</th><th>Type</th>
                        <th>Full Fee</th><th>Discount</th><th>Net Fee</th><th>Paid</th>
                        <th>Balance</th><th>Status</th><th>Due</th><th>Action</th>
                    </tr></thead>
                    <tbody id="stuTable"></tbody>
                </table></div>
                <div class="flex items-center justify-between gap-sm px-md py-sm border-t border-outline-variant bg-surface-container-lowest flex-wrap">
                    <span class="font-label-sm text-label-sm text-on-surface-variant whitespace-nowrap" id="stuPagI"></span>
                    <div class="flex items-center gap-xxs">
                        <button class="pg-nav" id="stuPagPrev" onclick="stuPgStep(-1)" aria-label="Previous page"><span class="mi sm">chevron_left</span></button>
                        <div class="pag-b" id="stuPagB"></div>
                        <button class="pg-nav" id="stuPagNext" onclick="stuPgStep(1)" aria-label="Next page"><span class="mi sm">chevron_right</span></button>
                    </div>
                    <select id="stuPerPageSel" onchange="stuPerPage=+this.value;stuPage=1;renderStudents()" class="w-auto flex-shrink-0 font-label-sm text-label-sm bg-surface-container-low border border-outline-variant rounded-lg px-xs py-xxs text-on-surface cursor-pointer">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- SEATS -->
        <div class="page" id="page-seats">
            <!-- Page Header -->
            <div class="sec-hd">
                <div><div class="sec-t">Seat Allocation</div><div class="sec-s">Batch seat map with live fee status — click any seat to view or assign</div></div>
                <div style="display:flex;gap:7px">
                    <button class="btn bg" data-action="add_batch" onclick="openM('mAddBatch')"><span class="mi sm">add</span> Add Batch</button>
                    <button class="btn bp" data-action="alloc_seat" onclick="openM('mAllocSeat')"><span class="mi sm">event_seat</span> Allocate Seat</button>
                </div>
            </div>

            <!-- Stat Cards -->
            <div class="grid grid-cols-3 gap-gutter mb-gutter">
                <div class="bg-surface border border-outline-variant rounded-xl shadow-sm flex items-center gap-md p-lg relative overflow-hidden">
                    <div class="absolute left-0 top-0 bottom-0 w-[3px] bg-primary rounded-l-xl"></div>
                    <div class="w-11 h-11 rounded-[11px] bg-primary-container/10 flex items-center justify-center flex-shrink-0 ml-1">
                        <span class="mi" style="color:var(--ac);font-size:20px">event_seat</span>
                    </div>
                    <div>
                        <div class="font-label-sm text-label-sm text-on-surface-variant uppercase tracking-wider">Total Seats</div>
                        <div class="font-headline-lg text-headline-lg font-bold text-on-surface" id="st-total">0</div>
                        <div class="font-label-sm text-label-sm text-on-surface-variant mt-xxs" id="st-batches">Across 0 batches</div>
                    </div>
                </div>
                <div class="bg-surface border border-outline-variant rounded-xl shadow-sm flex items-center gap-md p-lg relative overflow-hidden">
                    <div class="absolute left-0 top-0 bottom-0 w-[3px] bg-tertiary rounded-l-xl"></div>
                    <div class="w-11 h-11 rounded-[11px] bg-tertiary/10 flex items-center justify-center flex-shrink-0 ml-1">
                        <span class="mi fill" style="color:var(--em);font-size:20px">chair</span>
                    </div>
                    <div>
                        <div class="font-label-sm text-label-sm text-on-surface-variant uppercase tracking-wider">Vacant</div>
                        <div class="font-headline-lg text-headline-lg font-bold text-on-surface" id="st-vacant">0</div>
                        <div class="font-label-sm text-label-sm text-tertiary mt-xxs" id="st-vacant-pct">0% available</div>
                    </div>
                </div>
                <div class="bg-surface border border-outline-variant rounded-xl shadow-sm flex items-center gap-md p-lg relative overflow-hidden">
                    <div class="absolute left-0 top-0 bottom-0 w-[3px] bg-error rounded-l-xl"></div>
                    <div class="w-11 h-11 rounded-[11px] bg-error-container/30 flex items-center justify-center flex-shrink-0 ml-1">
                        <span class="mi fill" style="color:var(--ro);font-size:20px">person</span>
                    </div>
                    <div>
                        <div class="font-label-sm text-label-sm text-on-surface-variant uppercase tracking-wider">Occupied</div>
                        <div class="font-headline-lg text-headline-lg font-bold text-on-surface" id="st-occupied">0</div>
                        <div class="font-label-sm text-label-sm text-on-surface-variant mt-xxs" id="st-occ-pct">0% occupancy</div>
                    </div>
                </div>
            </div>

            <!-- Legend bar -->
            <div class="bg-surface border border-outline-variant rounded-xl shadow-sm px-lg py-sm flex flex-wrap items-center gap-lg mb-gutter">
                <span class="font-label-sm text-label-sm text-outline uppercase tracking-widest">Legend</span>
                <div class="w-px h-4 bg-outline-variant"></div>
                <div class="flex items-center gap-xs"><span class="mi fill text-[15px]" style="color:#94a3b8">chair</span><span class="font-label-md text-label-md text-on-surface-variant">Vacant</span></div>
                <div class="flex items-center gap-xs"><span class="mi fill text-[15px]" style="color:#6366f1">person</span><span class="font-label-md text-label-md text-on-surface-variant">Paid &amp; Occupied</span></div>
                <div class="flex items-center gap-xs"><span class="mi text-[15px]" style="color:var(--gd)">schedule</span><span class="font-label-md text-label-md text-on-surface-variant">Fee Pending / Partial</span></div>
                <div class="flex items-center gap-xs"><span class="mi text-[15px]" style="color:var(--ro)">warning</span><span class="font-label-md text-label-md text-on-surface-variant">Fee Overdue</span></div>
                <div class="ml-auto"><span class="font-label-md text-label-md text-outline" id="seatSearchStatus"></span></div>
            </div>

            <!-- Two-column layout -->
            <div class="grid gap-gutter items-start seat-split" style="grid-template-columns:1fr 300px">

                <!-- LEFT: Shift tabs + active batch seat grid -->
                <div>
                    <div id="seatBatchTabs" class="flex flex-wrap gap-xxs mb-gutter bg-surface border border-outline-variant rounded-xl p-xxs shadow-sm"></div>
                    <div id="seatBatchGrid"></div>
                </div>

                <!-- RIGHT: Detail Panel (sticky) -->
                <div class="bg-surface border border-outline-variant rounded-xl shadow-sm sticky top-[74px] overflow-hidden" id="detailPanel">
                    <div class="px-lg py-sm border-b border-outline-variant flex items-center justify-between bg-surface-container-low">
                        <span class="font-headline-md text-headline-md font-bold text-on-surface">Seat Details</span>
                        <span class="mi sm text-outline">info</span>
                    </div>
                    <div id="seatDetailPanel" style="max-height:calc(100vh - 170px);overflow-y:auto">
                        <div class="p-xl text-center">
                            <span class="mi fill text-outline text-[46px] block mb-md" style="opacity:.3">chair</span>
                            <div class="font-body-md text-body-md font-semibold text-on-surface-variant">Click any seat to view details</div>
                            <div class="font-label-md text-label-md text-outline mt-xs leading-relaxed">Vacant → assign a student<br/>Occupied → full profile &amp; actions</div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- ATTENDANCE -->
        <div class="page" id="page-attendance">
            <div class="sec-hd">
                <div><div class="sec-t">Attendance</div><div class="sec-s" id="attLbl"></div></div>
                <div style="display:flex;gap:7px;align-items:center;flex-wrap:wrap">
                    <select id="attBatchF" onchange="attPage=1;renderAtt()" style="font-size:12px;padding:6px 9px"><option value="all">All Batches</option></select>
                    <button class="btn bp" onclick="saveAtt()"><span class="mi sm">save</span>Save</button>
                    <button class="btn bg" onclick="markAll(true)">✓ All Present</button>
                    <button class="btn bd" onclick="markAll(false)" style="font-size:11px">✗ All Absent</button>
                </div>
            </div>
            <div class="stats-grid" style="grid-template-columns:repeat(4,1fr)">
                <div class="sc" style="--ca:var(--em)"><div class="s-lb">Present</div><div class="s-vl" id="at-p">0</div></div>
                <div class="sc" style="--ca:var(--ro)"><div class="s-lb">Absent</div><div class="s-vl" id="at-a">0</div></div>
                <div class="sc" style="--ca:var(--gd)"><div class="s-lb">Rate</div><div class="s-vl" id="at-r">0%</div></div>
                <div class="sc" style="--ca:var(--ac)"><div class="s-lb">Total</div><div class="s-vl" id="at-t">0</div></div>
            </div>

            <!-- Live Check-In Feed: QR + Biometric -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px">
                <!-- QR Feed -->
                <div class="panel">
                    <div class="ph">
                        <div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">qr_code_scanner</span>QR Check-Ins</div>
                        <div style="display:flex;align-items:center;gap:8px">
                            <span id="qrScanCount" style="font-size:11px;color:var(--tx3)">0 scans</span>
                            <button class="btn bg" style="font-size:10px;padding:4px 8px" onclick="loadQRScans()"><span class="mi sm">refresh</span></button>
                        </div>
                    </div>
                    <div class="pb" id="qrScanList" style="padding:10px;max-height:220px;overflow-y:auto">
                        <div style="text-align:center;padding:20px;color:var(--tx3);font-size:12px">No QR check-ins yet today</div>
                    </div>
                </div>
                <!-- Biometric Feed -->
                <div class="panel">
                    <div class="ph">
                        <div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">fingerprint</span>Biometric Check-Ins</div>
                        <div style="display:flex;align-items:center;gap:8px">
                            <span id="bioAttCount" style="font-size:11px;color:var(--tx3)">0 punches</span>
                            <div id="bioDeviceDot" style="width:8px;height:8px;border-radius:50%;background:#e2e8f0;flex-shrink:0" title="Device status"></div>
                            <button class="btn bg" style="font-size:10px;padding:4px 8px" onclick="loadAttBiometric()"><span class="mi sm">refresh</span></button>
                        </div>
                    </div>
                    <div class="pb" id="bioAttList" style="padding:10px;max-height:220px;overflow-y:auto">
                        <div style="text-align:center;padding:20px;color:var(--tx3);font-size:12px">No biometric punches yet today</div>
                    </div>
                </div>
            </div>

            <!-- Attendance Table with check-in/out + hours -->
            <div class="panel"><div class="tw"><table>
                        <thead><tr><th>Student</th><th>Batch</th><th>Seat</th><th>Fee Status</th><th>Check In</th><th>Check Out</th><th>Hours</th><th>Attend.</th><th>Toggle</th></tr></thead>
                        <tbody id="attTable"></tbody>
                    </table></div>
                <div class="pag">
                    <span class="pag-i" id="attPagI"></span>
                    <div class="pag-b" id="attPagB"></div>
                    <select id="attPerPageSel" onchange="attPerPage=+this.value;attPage=1;renderAtt()" style="font-size:11px;padding:3px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf2);color:var(--tx);cursor:pointer;width:auto;flex-shrink:0">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div></div>
        </div>

        <!-- BIOMETRIC -->
        <div class="page" id="page-biometric">
            <div class="sec-hd">
                <div><div class="sec-t">Biometric Door System</div><div class="sec-s">Hikvision DS-K1T320EFWX-B · eSSL X990 · Realtime RS9N attendance tracking</div></div>
                <div style="display:flex;gap:7px;align-items:center">
                    <button class="btn bg" onclick="loadBiometric()"><span class="mi sm">refresh</span> Refresh</button>
                </div>
            </div>
            <!-- Device Status Row -->
            <div id="bioDeviceCards" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px;margin-bottom:16px">
                <div style="text-align:center;padding:24px;color:var(--tx3);font-size:13px;grid-column:1/-1">Loading devices…</div>
            </div>
            <!-- Fee Gate Toggle + ADMS URL -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px">
                <div class="panel">
                    <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">lock</span>Fee Gate</div></div>
                    <div class="pb">
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
                            <div>
                                <div style="font-size:13px;font-weight:700;color:var(--tx)">Block overdue students at door</div>
                                <div style="font-size:11px;color:var(--tx3);margin-top:3px">If ON — students with overdue fee cannot enter even if fingerprint matches</div>
                            </div>
                            <label style="position:relative;display:inline-block;width:44px;height:24px;flex-shrink:0;margin-left:12px">
                                <input type="checkbox" id="feeGateToggle" onchange="toggleFeeGate(this.checked)" style="opacity:0;width:0;height:0;position:absolute">
                                <span id="feeGateSlider" style="position:absolute;cursor:pointer;inset:0;background:#e2e8f0;border-radius:34px;transition:.3s"><span id="feeGateThumb" style="position:absolute;height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></span>
                            </label>
                        </div>
                        <div id="feeGateStatus" style="font-size:11px;font-weight:700;color:var(--tx3)">Loading…</div>
                    </div>
                </div>
                <div class="panel">
                    <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">link</span>ADMS Server URL</div></div>
                    <div class="pb">
                        <div style="font-size:12px;color:var(--tx2);margin-bottom:8px">Enter this URL in your device ADMS / Push Server settings (eSSL / ZKTeco). For Hikvision DS-K1T320EFWX-B use <code>/hikvision?key=YOUR_KEY</code> instead, with the key set in core/biometric.php.</div>
                        <div style="display:flex;gap:7px">
                            <input id="admsUrl" readonly style="flex:1;font-size:11px;font-family:var(--fm);background:var(--sf2)" value="">
                            <button class="btn bg" style="font-size:11px;flex-shrink:0" onclick="navigator.clipboard?.writeText(document.getElementById('admsUrl').value).then(()=>toast('URL copied!','ok'))"><span class="mi sm">content_copy</span></button>
                        </div>
                        <div style="margin-top:8px;font-size:11px;color:var(--tx3)">Port: <b>80</b> (HTTP) or <b>443</b> (HTTPS) · Path auto-appended by device</div>
                    </div>
                </div>
            </div>
            <!-- Hikvision DS-K1T320EFWX-B setup -->
            <div class="panel">
                <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">face</span>Hikvision DS-K1T320EFWX-B (face + fingerprint)</div></div>
                <div class="pb">
                    <div style="font-size:12px;color:var(--tx2);margin-bottom:8px">Set this address as the event push (HTTP Listening) target on the device. Replace <b>YOUR_KEY</b> with the key set in <code>core/biometric.php</code>.</div>
                    <div style="display:flex;gap:7px">
                        <input id="hikUrl" readonly style="flex:1;font-size:11px;font-family:var(--fm);background:var(--sf2)" value="">
                        <button class="btn bg" style="font-size:11px;flex-shrink:0" onclick="navigator.clipboard?.writeText(document.getElementById('hikUrl').value).then(()=>toast('Hikvision URL copied!','ok'))"><span class="mi sm">content_copy</span> Copy</button>
                    </div>
                    <ol style="font-size:12px;color:var(--tx2);margin:10px 0 0 18px;line-height:1.7">
                        <li>Device web page → Configuration → Network → Advanced → Integration (or HTTP Listening).</li>
                        <li>Addressing format: <b>Domain name</b>. Host: <b>ccl.optms.co.in</b>. Protocol: <b>HTTPS</b>. Port: <b>443</b>. URL: <b>/hikvision?key=YOUR_KEY</b>.</li>
                        <li>Set each person's Employee No. to the student number (1, 2, 3…). The app maps 1 → STU-001.</li>
                    </ol>
                </div>
            </div>
            <!-- Today's Punch Log -->
            <div class="panel">
                <div class="ph">
                    <div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">fingerprint</span>Today's Biometric Punches</div>
                    <div style="display:flex;align-items:center;gap:8px">
                        <span id="bioPunchCount" style="font-size:11px;color:var(--tx3)">0 punches</span>
                        <button class="btn bg" style="font-size:10px;padding:4px 8px" onclick="loadBiometric()"><span class="mi sm">refresh</span></button>
                    </div>
                </div>
                <div class="pb" id="bioPunchList" style="padding:10px">
                    <div style="text-align:center;padding:24px;color:var(--tx3);font-size:13px">No punches today</div>
                </div>
            </div>
        </div>

        <!-- BOOKS -->
        <div class="page" id="page-books">
            <div class="sec-hd">
                <div><div class="sec-t">Books Catalog</div><div class="sec-s" id="bkCount"></div></div>
                <div style="display:flex;gap:7px;align-items:center">
                    <input placeholder="Search…" style="width:130px;font-size:11.5px" oninput="bkSrch(this.value)">
                    <select id="bkCatF" onchange="renderBooks()" style="font-size:12px;padding:6px 9px"><option value="all">All</option><option>Academic</option><option>Self-Help</option><option>Fiction</option><option>Science</option></select>
                    <button class="btn bp" data-action="add_book" onclick="openM('mAddBook')">+ Add Book</button>
                </div>
            </div>
            <div class="panel"><div class="tw"><table>
                        <thead><tr><th>Book</th><th>Author</th><th>Category</th><th>Copies</th><th>Available</th><th>Shelf</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody id="bkTable"></tbody>
                    </table></div>
                <div class="pag"><span class="pag-i" id="bkPagI"></span><div class="pag-b" id="bkPagB"></div>
                    <select id="bkPerPageSel" onchange="bkPerPage=+this.value;bkPage=1;renderBooks()" style="font-size:11px;padding:3px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf2);color:var(--tx);cursor:pointer;width:auto;flex-shrink:0">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div></div>
        </div>

        <!-- TRANSACTIONS -->
        <div class="page" id="page-transactions">
            <div class="sec-hd">
                <div><div class="sec-t">Issue & Returns</div><div class="sec-s" id="txCount"></div></div>
                <div style="display:flex;gap:7px"><button class="btn bp" data-action="issue_book" onclick="openM('mIssueBook')">📤 Issue</button><button class="btn bg" data-action="return_book" onclick="openM('mReturnBook')">📩 Return</button></div>
            </div>
            <div class="stats-grid" style="grid-template-columns:repeat(4,1fr)">
                <div class="sc" style="--ca:var(--vi)"><div class="s-lb">Issued</div><div class="s-vl" id="tx-is">0</div></div>
                <div class="sc" style="--ca:var(--ro)"><div class="s-lb">Overdue</div><div class="s-vl" id="tx-od">0</div></div>
                <div class="sc" style="--ca:var(--em)"><div class="s-lb">Returned</div><div class="s-vl" id="tx-rt">0</div></div>
                <div class="sc" style="--ca:var(--gd)"><div class="s-lb">Fine Collected</div><div class="s-vl" id="tx-fn">₹0</div></div>
            </div>
            <div class="panel"><div class="tw"><table>
                        <thead><tr><th>Student</th><th>Book</th><th>Issue Date</th><th>Due Date</th><th>Return Date</th><th>Fine</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody id="txTable"></tbody>
                    </table></div>
                <div class="pag">
                    <span class="pag-i" id="txPagI"></span>
                    <div class="pag-b" id="txPagB"></div>
                    <select id="txPerPageSel" onchange="txPerPage=+this.value;txPage=1;renderTx()" style="font-size:11px;padding:3px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf2);color:var(--tx);cursor:pointer;width:auto;flex-shrink:0">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div></div>
        </div>

        <!-- FEES -->
        <div class="page" id="page-fees">
            <div class="sec-hd">
                <div><div class="sec-t">Fee Management</div></div>
                <div style="display:flex;gap:7px;flex-wrap:wrap">
                    <button class="btn bp" data-action="collect_fee" onclick="openM('mCollectFee')">💳 Collect Fee</button>
                    <button class="btn bwa" onclick="waBulkFee()" style="font-size:11px"><span class="mi sm">chat</span>WA Reminders</button>
                    <button class="btn bg" onclick="sendReminders()" style="font-size:11px">📣 Send Reminders</button>
                </div>
            </div>
            <div class="stats-grid">
                <div class="sc" style="--ca:var(--em)"><div class="s-row"><div class="s-ic" style="background:var(--c-green)"><span class="mi" style="color:var(--em);font-size:17px">check_circle</span></div><span class="s-lb">Collected</span></div><div class="s-vl" id="fc-c">₹0</div><div class="s-mt" id="fc-cm"></div></div>
                <div class="sc" style="--ca:var(--sk)"><div class="s-row"><div class="s-ic" style="background:var(--c-sky)"><span class="mi" style="color:var(--sk);font-size:17px">timelapse</span></div><span class="s-lb">Partial Payments</span></div><div class="s-vl" id="fc-pp">0</div><div class="s-mt" id="fc-ppm"></div></div>
                <div class="sc" style="--ca:var(--gd)"><div class="s-row"><div class="s-ic" style="background:var(--c-amber)"><span class="mi" style="color:var(--gd);font-size:17px">pending</span></div><span class="s-lb">Pending</span></div><div class="s-vl" id="fc-p">₹0</div><div class="s-mt" id="fc-pm"></div></div>
                <div class="sc" style="--ca:var(--ro)"><div class="s-row"><div class="s-ic" style="background:var(--c-rose)"><span class="mi" style="color:var(--ro);font-size:17px">warning</span></div><span class="s-lb">Overdue</span></div><div class="s-vl" id="fc-o">₹0</div><div class="s-mt" id="fc-om"></div></div>
            </div>
            <div class="panel">
                <div class="ph"><div class="pt">Fee Records</div>
                    <div style="display:flex;gap:7px;align-items:center;flex-wrap:wrap">
                        <input placeholder="Search…" style="width:120px;font-size:11.5px" oninput="feeSrch(this.value)">
                        <div class="tabs" id="feeTabs"><div class="tab active" onclick="feeFilt('all',this)">All</div><div class="tab" onclick="feeFilt('paid',this)">Paid</div><div class="tab" onclick="feeFilt('partial',this)">Partial</div><div class="tab" onclick="feeFilt('pending',this)">Pending</div><div class="tab" onclick="feeFilt('overdue',this)">Overdue</div></div>
                    </div>
                </div>
                <div class="tw"><table>
                        <thead><tr><th>Student</th><th>Batch</th><th>Full Fee</th><th>Discount</th><th>Net Fee</th><th>Paid Amt</th><th>Balance Due</th><th>Paid On</th><th>Status</th><th>Due Date</th><th>Action</th></tr></thead>
                        <tbody id="feeTable"></tbody>
                    </table></div>
                <div class="pag"><span class="pag-i" id="feePagI"></span><div class="pag-b" id="feePagB"></div>
                    <select id="feePerPageSel" onchange="feePerPage=+this.value;feePage=1;renderFees()" style="font-size:11px;padding:3px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf2);color:var(--tx);cursor:pointer;width:auto;flex-shrink:0">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- INVOICES -->
        <div class="page" id="page-invoices">
            <div class="sec-hd"><div><div class="sec-t">Invoices</div><div class="sec-s" id="invCount"></div></div><button class="btn bp" data-action="generate_invoice" onclick="openM('mGenInv')">+ Generate</button></div>
            <div class="panel"><div id="invRevSummary"></div><div class="tw"><table>
                        <thead><tr><th>Invoice #</th><th>Student</th><th>Type</th><th>Total Fee</th><th>Discount</th><th>Paid</th><th>Balance</th><th>Date</th><th>Mode</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody id="invTable"></tbody>
                    </table></div>
                <div class="pag">
                    <span class="pag-i" id="invPagI"></span>
                    <div class="pag-b" id="invPagB"></div>
                    <select id="invPerPageSel" onchange="invPerPage=+this.value;invPage=1;renderInv()" style="font-size:11px;padding:3px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf2);color:var(--tx);cursor:pointer;width:auto;flex-shrink:0">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div></div>
        </div>

        <!-- EXPENSES -->
        <div class="page" id="page-expenses">
            <div class="sec-hd"><div><div class="sec-t">Expenses</div></div><button class="btn bp" data-action="add_expense" onclick="openM('mExpense')">+ Add</button></div>
            <div class="stats-grid" style="grid-template-columns:repeat(3,1fr)">
                <div class="sc" style="--ca:var(--ro)"><div class="s-lb">Total Expenses</div><div class="s-vl" id="ex-t">₹0</div></div>
                <div class="sc" style="--ca:var(--em)"><div class="s-lb">Net Profit</div><div class="s-vl" id="ex-p">₹0</div></div>
                <div class="sc" style="--ca:var(--ac)"><div class="s-lb">Revenue</div><div class="s-vl" id="ex-r">₹0</div></div>
            </div>
            <div class="panel">
                <div class="ph"><div class="pt">Records</div><select id="exCatF" onchange="renderExp()" style="font-size:12px;padding:6px 9px"><option value="all">All</option><option>Utilities</option><option>Staff</option><option>Maintenance</option><option>Supplies</option><option>Books</option></select></div>
                <div class="pb" style="display:flex;flex-direction:column;gap:7px" id="expList"></div>
            </div>
        </div>

        <!-- ANALYTICS -->
        <div class="page" id="page-analytics">
            <div class="sec-hd"><div><div class="sec-t">Analytics</div></div></div>
            <div class="g3" id="analCards"></div>
            <div class="g2">
                <div class="panel"><div class="ph"><div class="pt">Monthly Revenue</div></div><div class="pb"><div style="display:flex;align-items:flex-end;gap:7px;height:110px" id="revChart"></div><div style="display:flex;justify-content:space-around;font-size:9px;color:var(--tx3);font-family:var(--fm);margin-top:5px"><span>Jan</span><span>Feb</span><span>Mar</span><span>Apr*</span></div></div></div>
                <div class="panel"><div class="ph"><div class="pt">Batch Occupancy</div></div><div class="pb" id="batchAnal"></div></div>
            </div>
        </div>

        <!-- REPORTS -->
        <div class="page" id="page-reports">
            <div class="sec-hd">
                <div><div class="sec-t">📊 Reports & Analytics</div><div class="sec-s">Generate, filter and export detailed reports</div></div>
            </div>

            <!-- Report Cards Grid -->
            <div class="grid4" style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:18px">
                <div class="rpt-card" onclick="openReport('monthly')" style="--rc:var(--ac)">
                    <div class="rpt-ic" style="background:var(--c-blue)"><span class="mi xl" style="color:var(--ac)">description</span></div>
                    <div class="rpt-lb">Monthly Summary</div>
                    <div class="rpt-ds">Revenue, expenses & profit</div>
                </div>
                <div class="rpt-card" onclick="openReport('fee')" style="--rc:var(--em)">
                    <div class="rpt-ic" style="background:var(--c-green)"><span class="mi xl" style="color:var(--em)">payments</span></div>
                    <div class="rpt-lb">Fee Report</div>
                    <div class="rpt-ds">Paid, pending & overdue</div>
                </div>
                <div class="rpt-card" onclick="openReport('outstanding')" style="--rc:var(--ro)">
                    <div class="rpt-ic" style="background:var(--c-rose)"><span class="mi xl" style="color:var(--ro)">warning</span></div>
                    <div class="rpt-lb">Outstanding Dues</div>
                    <div class="rpt-ds">Unpaid balances only</div>
                </div>
                <div class="rpt-card" onclick="openReport('batch')" style="--rc:var(--vi)">
                    <div class="rpt-ic" style="background:var(--c-purple)"><span class="mi xl" style="color:var(--vi)">groups</span></div>
                    <div class="rpt-lb">Batch-wise Summary</div>
                    <div class="rpt-ds">Revenue & headcount by batch</div>
                </div>
                <div class="rpt-card" onclick="openReport('books')" style="--rc:var(--gd)">
                    <div class="rpt-ic" style="background:var(--c-amber)"><span class="mi xl" style="color:var(--gd)">menu_book</span></div>
                    <div class="rpt-lb">Book Inventory</div>
                    <div class="rpt-ds">Stock & availability</div>
                </div>
                <div class="rpt-card" onclick="openReport('attendance')" style="--rc:var(--sk)">
                    <div class="rpt-ic" style="background:var(--c-sky)"><span class="mi xl" style="color:var(--sk)">fact_check</span></div>
                    <div class="rpt-lb">Attendance</div>
                    <div class="rpt-ds">Student presence today</div>
                </div>
                <div class="rpt-card" onclick="openReport('expense')" style="--rc:var(--or)">
                    <div class="rpt-ic" style="background:var(--c-orange)"><span class="mi xl" style="color:var(--or)">account_balance_wallet</span></div>
                    <div class="rpt-lb">Expense Report</div>
                    <div class="rpt-ds">All expenses by category</div>
                </div>
                <div class="rpt-card" onclick="openReport('student')" style="--rc:var(--tx2)">
                    <div class="rpt-ic" style="background:var(--sf2)"><span class="mi xl" style="color:var(--tx2)">badge</span></div>
                    <div class="rpt-lb">Student Directory</div>
                    <div class="rpt-ds">Full student list</div>
                </div>
            </div>

            <!-- Filters Bar (shown when a report is active) -->
            <div id="rptFilters" style="display:none;margin-bottom:14px">
                <div class="panel" style="margin-bottom:0">
                    <div class="pb" style="padding:12px 16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                        <span style="font-size:11px;font-weight:700;color:var(--tx3);font-family:var(--fm);text-transform:uppercase;letter-spacing:.8px">Filters:</span>
                        <!-- Month filter -->
                        <div id="flt-month-wrap" style="display:none;align-items:center;gap:6px">
                            <label style="font-size:11px;color:var(--tx3)">Month</label>
                            <select id="flt-month" onchange="applyRptFilters()" style="font-size:11px;padding:4px 8px;width:auto">
                                <option value="">All Months</option>
                            </select>
                        </div>
                        <!-- Fee status filter -->
                        <div id="flt-status-wrap" style="display:none;align-items:center;gap:6px">
                            <label style="font-size:11px;color:var(--tx3)">Status</label>
                            <select id="flt-status" onchange="applyRptFilters()" style="font-size:11px;padding:4px 8px;width:auto">
                                <option value="">All</option>
                                <option value="paid">Paid</option>
                                <option value="pending">Pending</option>
                                <option value="partial">Partial</option>
                                <option value="overdue">Overdue</option>
                            </select>
                        </div>
                        <!-- Batch filter -->
                        <div id="flt-batch-wrap" style="display:none;align-items:center;gap:6px">
                            <label style="font-size:11px;color:var(--tx3)">Batch</label>
                            <select id="flt-batch" onchange="applyRptFilters()" style="font-size:11px;padding:4px 8px;width:auto">
                                <option value="">All Batches</option>
                            </select>
                        </div>
                        <!-- Expense category filter -->
                        <div id="flt-cat-wrap" style="display:none;align-items:center;gap:6px">
                            <label style="font-size:11px;color:var(--tx3)">Category</label>
                            <select id="flt-cat" onchange="applyRptFilters()" style="font-size:11px;padding:4px 8px;width:auto">
                                <option value="">All Categories</option>
                            </select>
                        </div>
                        <!-- Active / Archived roster filter (Student Directory only) -->
                        <div id="flt-roster-wrap" style="display:none;align-items:center;gap:6px">
                            <label style="font-size:11px;color:var(--tx3)">Roster</label>
                            <select id="flt-roster" onchange="applyRptFilters()" style="font-size:11px;padding:4px 8px;width:auto">
                                <option value="active" selected>Active</option>
                                <option value="archived">Archived</option>
                            </select>
                        </div>
                        <div style="margin-left:auto;display:flex;gap:8px">
                            <button class="btn bg" onclick="exportRptCSV()" style="font-size:11px"><span class="mi sm">download</span> CSV</button>
                            <button class="btn bg" onclick="printReport()" style="font-size:11px"><span class="mi sm">print</span> Print</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Report Output Panel -->
            <div class="panel" id="rptOut" style="display:none">
                <div class="ph">
                    <div style="display:flex;align-items:center;gap:10px">
                        <button class="btn bg" onclick="closeReport()" style="font-size:11px;padding:5px 9px"><span class="mi sm">arrow_back</span></button>
                        <div class="pt" id="rptTitle">Report</div>
                        <span id="rptMeta" style="font-size:11px;color:var(--tx3)"></span>
                    </div>
                </div>
                <!-- Summary stat row for the report -->
                <div id="rptStatsWrap" style="padding:0 0 0 0"></div>
                <div class="pb" id="rptBody"></div>
            </div>
        </div>

        <!-- ARCHIVED STUDENTS -->
        <div class="page" id="page-archived">
            <div class="sec-hd">
                <div>
                    <div class="sec-t">🗄️ Archived Students</div>
                    <div class="sec-s">Students removed from active list — can be restored or permanently deleted</div>
                </div>
                <div style="display:flex;gap:8px;align-items:center">
                    <input id="archSrch" placeholder="Search archived…" oninput="archPage=1;renderArchived(this.value)" style="font-size:12px;padding:6px 11px;width:200px">
                </div>
            </div>
            <!-- Stats -->
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px">
                <div class="sc" style="--ca:var(--or)"><div class="s-lb">Archived Students</div><div class="s-vl" id="arch-count">0</div><div class="s-mt">Removed from active list</div></div>
                <div class="sc" style="--ca:var(--ro)"><div class="s-lb">Total Dues Left</div><div class="s-vl" id="arch-dues">₹0</div><div class="s-mt">Outstanding at time of archive</div></div>
                <div class="sc" style="--ca:var(--em)"><div class="s-lb">Total Collected</div><div class="s-vl" id="arch-paid">₹0</div><div class="s-mt">Fees collected from archived</div></div>
            </div>
            <div class="panel">
                <div class="ph"><div class="pt">Archived List</div><span id="archMeta" style="font-size:11px;color:var(--tx3)"></span></div>
                <div class="tw">
                    <table>
                        <thead><tr>
                            <th>Student</th><th>Batch</th><th>Course</th><th>Phone</th>
                            <th>Fee Status</th><th>Balance</th><th>Archived On</th><th>Archived By</th><th>Actions</th>
                        </tr></thead>
                        <tbody id="archTable"><tr><td colspan="9" style="text-align:center;padding:28px;color:var(--tx3)">Loading…</td></tr></tbody>
                    </table>
                </div>
                <div class="pag">
                    <span class="pag-i" id="archPagI"></span>
                    <div class="pag-b" id="archPagB"></div>
                    <select id="archPerPageSel" onchange="archPerPage=+this.value;archPage=1;renderArchived(document.getElementById('archSrch').value)" style="font-size:11px;padding:3px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf2);color:var(--tx);cursor:pointer;width:auto;flex-shrink:0">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- WHATSAPP -->
        <div class="page" id="page-whatsapp">
            <div class="sec-hd"><div><div class="sec-t">💬 WhatsApp Messaging</div><div class="sec-s">Auto-send fee, enrollment &amp; reminder messages</div></div><div style="display:flex;align-items:center;gap:8px"><button class="btn bwa" style="font-size:11px;gap:6px" onclick="openM('mWaQR')"><span class="mi sm">qr_code_scanner</span>Connect QR</button></div></div>

            <!-- Template Grid Section -->
            <div class="wa-section" style="margin-bottom:14px">
                <div class="wa-section-hd"><div class="pt" style="color:var(--wa2)">📋 Message Templates</div><span style="font-size:11px;color:var(--tx3)">Click any template to compose &amp; send</span></div>
                <div style="padding:16px"><div class="grid4" style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px" id="waTemplateGrid"></div></div>
            </div>

            <!-- Compose + Preview Section -->
            <div class="g2" style="margin-bottom:14px">
                <div class="wa-section">
                    <div class="wa-section-hd"><div class="pt">✍ Compose Message</div></div>
                    <div class="wa-compose-row">
                        <div class="wa-compose-field"><label>Select Student(s)</label><select id="wa-stu" onchange="waUpdatePreview()"><option value="">-- Select Student --</option><option value="all">📢 All Students</option><option value="pending_all">⏳ All Pending + Partial</option><option value="overdue">🚨 All Overdue</option></select></div>
                        <div class="wa-compose-field"><label>Template</label><select id="wa-tpl" onchange="waLoadTemplate()"><option value="">-- Select Template --</option><option value="welcome">🎉 Welcome / Enrollment</option><option value="fee_due">💰 Fee Due Reminder</option><option value="fee_overdue">🚨 Fee Overdue Alert</option><option value="partial_payment">💳 Partial Payment Received</option><option value="fee_receipt">✅ Fee Payment Receipt</option><option value="discount_applied">🎁 Discount Applied</option><option value="book_due">📚 Book Return Reminder</option><option value="book_overdue">⚠ Book Overdue Fine</option><option value="seat_allotted">🪑 Seat Allotment</option><option value="holiday">📅 Holiday Notice</option><option value="custom">✏ Custom Message</option></select></div>
                        <div class="wa-compose-field"><label>Message</label><textarea id="wa-msg" rows="8" placeholder="Select a template…" oninput="waUpdatePreview()" style="font-size:12px;line-height:1.6;min-height:140px"></textarea></div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn bwa" onclick="waSend()" style="flex:1">💬 Send via WhatsApp</button><button class="btn bg" onclick="waCopy()" style="font-size:11px"><span class="mi sm">content_copy</span>Copy</button><button class="btn bg" onclick="waSchedule()" style="font-size:11px">⏰ Schedule</button></div>
                        <div id="wa-send-info" style="margin-top:4px;font-size:11px;color:var(--tx3)"></div>
                    </div>
                </div>
                <div class="wa-section">
                    <div class="wa-section-hd"><div class="pt">👁 Preview</div><span style="font-size:10px;color:var(--tx3)">WhatsApp appearance</span></div>
                    <div style="padding:16px">
                        <div class="wa-preview-box">
                            <div class="wa-preview-contact">
                                <div style="width:32px;height:32px;border-radius:50%;background:var(--wa);display:flex;align-items:center;justify-content:center;font-size:16px">📚</div>
                                <div><div style="font-size:13px;font-weight:700;color:#1a1a1a">OPTMS Tech Library</div><div style="font-size:10px;color:#666">Official Account</div></div>
                            </div>
                            <div class="wa-preview" id="waPreview">Select a template to preview…</div>
                        </div>
                        <div style="margin-top:12px">
                            <div style="font-size:10px;color:var(--tx3);font-family:var(--fm);margin-bottom:6px;text-transform:uppercase;letter-spacing:.8px">Recent Sends</div>
                            <div id="waSendLog" style="display:flex;flex-direction:column;gap:5px;max-height:140px;overflow-y:auto"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bulk Send Section -->
            <div class="wa-section">
                <div class="wa-section-hd"><div class="pt">📢 Bulk Send</div></div>
                <div style="padding:16px"><div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px">
                        <div class="wa-bulk-card"><div style="font-size:22px;margin-bottom:6px">🎉</div><div style="font-weight:600;font-size:12px;margin-bottom:3px">Welcome New</div><div style="font-size:10px;color:var(--tx3);margin-bottom:10px">This month's enrollments</div><button class="btn bwa" style="width:100%;font-size:11px" onclick="bulkSend('welcome')">Send (<span id="bk-welcome">0</span>)</button></div>
                        <div class="wa-bulk-card"><div style="font-size:22px;margin-bottom:6px">⏳</div><div style="font-weight:600;font-size:12px;margin-bottom:3px">Fee Pending</div><div style="font-size:10px;color:var(--tx3);margin-bottom:10px">Pending + partial</div><button class="btn bwa" style="width:100%;font-size:11px;background:#e67e22" onclick="bulkSend('pending')">Send (<span id="bk-pending">0</span>)</button></div>
                        <div class="wa-bulk-card"><div style="font-size:22px;margin-bottom:6px">🚨</div><div style="font-weight:600;font-size:12px;margin-bottom:3px">Fee Overdue</div><div style="font-size:10px;color:var(--tx3);margin-bottom:10px">Critical overdue</div><button class="btn bd" data-action="send_whatsapp" style="width:100%;font-size:11px" onclick="bulkSend('overdue')">Send (<span id="bk-overdue2">0</span>)</button></div>
                        <div class="wa-bulk-card"><div style="font-size:22px;margin-bottom:6px">📚</div><div style="font-weight:600;font-size:12px;margin-bottom:3px">Book Overdue</div><div style="font-size:10px;color:var(--tx3);margin-bottom:10px">Return reminders</div><button class="btn" style="width:100%;font-size:11px;background:var(--vi);color:#fff" onclick="bulkSend('bookoverdue')">Send (<span id="bk-bookod">0</span>)</button></div>
                    </div></div>
            </div>
        </div>

        <!-- STAFF -->
        <div class="page" id="page-staff">
            <div class="sec-hd"><div><div class="sec-t">Staff & Users</div><div class="sec-s" id="staffCount"></div></div><button class="btn bp" data-action="add_staff" onclick="openM('mAddStaff')"><span class="mi sm">person_add</span>Add Staff</button></div>
            <div class="panel"><div class="tw"><table>
                        <thead><tr><th>Staff</th><th>Role</th><th>Email</th><th>Phone</th><th>Permissions</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody id="staffTable"></tbody>
                    </table></div>
                <div class="pag">
                    <span class="pag-i" id="staffPagI"></span>
                    <div class="pag-b" id="staffPagB"></div>
                    <select id="staffPerPageSel" onchange="staffPerPage=+this.value;staffPage=1;renderStaff()" style="font-size:11px;padding:3px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf2);color:var(--tx);cursor:pointer;width:auto;flex-shrink:0">
                        <option value="10" selected>10 / page</option>
                        <option value="15">15 / page</option>
                        <option value="25">25 / page</option>
                        <option value="9999">All</option>
                    </select>
                </div></div>
        </div>


        <!-- RENEWAL -->
        <div class="page" id="page-renewal">
            <div class="sec-hd">
                <div><div class="sec-t">Student Renewals</div><div class="sec-s">Overdue hold, grace queue and seat renewals</div></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button class="btn bp" onclick="bulkRenew()"><span class="mi sm">autorenew</span> Bulk Renew All Due</button>
                </div>
            </div>
            <div class="rw-kpis" id="rwKpis"></div>
            <div class="rw-grid">
                <section class="rw-card" id="rwLayout"></section>
                <section class="rw-card" id="rwQueue"></section>
                <section class="rw-card" id="rwDetail"></section>
            </div>
            <section class="rw-card" id="rwGate" style="margin-top:14px"></section>
        </div>

        <!-- SUBSCRIPTION -->
        <div class="page" id="page-subscription">
            <div class="sec-hd">
                <div><div class="sec-t">Subscription</div><div class="sec-s">Plan, usage and billing for this account</div></div>
            </div>
            <div id="subBody"></div>
        </div>

        <!-- STAFF ATTENDANCE -->
        <div class="page" id="page-staff_attendance">
            <div class="sec-hd">
                <div><div class="sec-t">👥 Staff Attendance & Salary</div><div class="sec-s">Mark daily attendance and calculate monthly salary</div></div>
                <div style="display:flex;gap:8px;align-items:center">
                    <input type="date" id="staffAttDate" onchange="renderStaffAtt()" style="font-size:12px;padding:5px 9px">
                    <button class="btn bp" onclick="saveStaffAtt()">💾 Save Attendance</button>
                </div>
            </div>
            <div class="g2">
                <div class="panel"><div class="ph"><div class="pt">📋 Today's Attendance</div></div>
                    <div class="pb"><div id="staffAttList"></div></div>
                </div>
                <div class="panel"><div class="ph">
                        <div class="pt">💰 Monthly Salary</div>
                        <select id="staffSalMonth" onchange="renderStaffSalary()" style="font-size:11px;padding:5px 9px"></select>
                    </div>
                    <div class="pb"><div id="staffSalList"></div>
                        <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--br);display:flex;justify-content:space-between;align-items:center">
                            <span style="font-size:12px;font-weight:600">Total Payable</span>
                            <span style="font-size:16px;font-weight:700;font-family:var(--fm);color:var(--ac)" id="staffSalTotal">₹0</span>
                            <button class="btn bp" id="saveSalBtn" onclick="saveSalaries()">💰 Save Salaries</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="panel" style="margin-top:14px"><div class="ph"><div class="pt">📊 Attendance Summary</div></div>
                <div class="pb"><div id="staffAttSummary" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px"></div></div>
            </div>
        </div>

        <!-- AUDIT LOG -->
        <div class="page" id="page-audit">
            <div class="audit-page-hd">
                <div class="audit-hd-left">
                    <div class="audit-page-title"><span class="mi" style="vertical-align:middle;margin-right:8px;font-size:22px;color:var(--ac)">manage_search</span>Audit Log</div>
                    <div class="audit-page-sub">Every action recorded — who did what, and when</div>
                </div>
                <div class="audit-hd-actions">
                    <button class="audit-btn-export" onclick="auditExportCSV()">
                        <span class="mi sm">download</span> Export CSV
                    </button>
                    <button class="audit-btn-clear" onclick="clearAudit()">
                        <span class="mi sm">delete_sweep</span> Clear Log
                    </button>
                </div>
            </div>
            <!-- Stat chips -->
            <div class="audit-stats-row" id="auditStats"></div>
            <!-- Search + filters — single row 3 columns -->
            <div class="audit-search-bar">
                <div class="audit-srch-wrap">
                    <span class="mi audit-srch-ico" style="font-size:15px">search</span>
                    <input type="text" id="auditSearch" placeholder="Search actions, staff, or type…" oninput="renderAudit()">
                </div>
                <select class="audit-flt-sel" id="auditFilter" onchange="renderAudit()">
                    <option value="all">All types</option>
                    <option value="fee">Fee</option>
                    <option value="student">Student</option>
                    <option value="book">Book</option>
                    <option value="staff">Staff</option>
                    <option value="renewal">Renewal</option>
                    <option value="whatsapp">WhatsApp</option>
                    <option value="settings">Settings</option>
                    <option value="other">Other</option>
                </select>
                <select class="audit-flt-sel" id="auditWhoFilter" onchange="renderAudit()">
                    <option value="all">All staff</option>
                </select>
            </div>
            <!-- Log panel -->
            <div class="audit-panel">
                <div class="audit-panel-hd">
                    <div class="audit-panel-title">Activity History</div>
                    <span class="audit-count-pill" id="auditCount">0 entries</span>
                </div>
                <div id="auditList"></div>
                <div class="audit-pagination" id="auditPg" style="display:none">
                    <span class="audit-pg-info" id="auditPgInfo"></span>
                    <div class="audit-pg-btns" id="auditPgBtns"></div>
                </div>
            </div>
        </div>

        <!-- NOTIFICATIONS -->
        <div class="page" id="page-holdrules"><div id="hrRoot"></div></div>
        <div class="page" id="page-notifications">
            <div class="nr-wrap">
                <div class="nr-hd">
                    <div class="nr-title">Notifications &amp; Reminders</div>
                    <span class="nr-act" id="nrAct">0 Actionable</span>
                    <span class="nr-grow"></span>
                    <button class="nr-link" onclick="markAllRead()">Mark all read</button>
                    <button class="nr-gear" aria-label="Notification settings" onclick="navTo('settings')"><span class="mi sm">settings</span></button>
                </div>
                <div class="nr-tabs" id="nrTabs"></div>
                <div class="nr-list" id="notifList"></div>
                <div class="nr-ft">
                    <span class="nr-live"><span class="nr-dot"></span>Auto WhatsApp: Daily 9:00 AM</span>
                    <button class="nr-link" onclick="navTo('renewal')">Open Bulk Dues &amp; Reminders <span class="mi sm">arrow_forward</span></button>
                </div>
            </div>
        </div>
        <div class="page" id="page-settings">
            <div class="sec-hd"><div><div class="sec-t">Settings</div><div class="sec-s">App & library configuration</div></div></div>
            <div class="g2">
                <div>
                    <!-- Library Logo Upload -->
                    <div class="panel" style="margin-bottom:14px">
                        <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">add_photo_alternate</span>Library Logo</div></div>
                        <div class="pb">
                            <div style="display:flex;align-items:center;gap:18px">
                                <div style="position:relative;width:72px;height:72px;flex-shrink:0;border-radius:12px;border:2px dashed var(--br2);overflow:hidden;display:flex;align-items:center;justify-content:center;background:var(--sf2)">
                                    <span class="mi xl" style="color:var(--br2)" id="logo-placeholder">image</span>
                                    <img id="logo-preview" src="" alt="Logo" style="display:none;position:absolute;inset:0;width:72px;height:72px;object-fit:contain;border-radius:10px">
                                </div>
                                <div style="flex:1">
                                    <div style="font-size:13px;font-weight:600;color:var(--tx);margin-bottom:2px">Library Logo</div>
                                    <div style="font-size:11px;color:var(--tx3);margin-bottom:10px">Shown in sidebar & invoices (JPG/PNG, max 2MB)</div>
                                    <div style="display:flex;align-items:center;gap:10px">
                                        <label style="cursor:pointer">
                                            <input type="file" id="logo-file-input" accept="image/jpeg,image/png,image/webp" style="display:none" onchange="uploadLogo()">
                                            <span class="btn bp" style="pointer-events:none"><span class="mi sm">upload</span> Choose Logo</span>
                                        </label>
                                        <button class="btn bg" onclick="removeLogo()" id="logo-remove-btn" style="display:none"><span class="mi sm">close</span> Remove</button>
                                        <span id="logo-status" style="font-size:11px;color:var(--tx3)"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Library Info -->
                    <div class="panel"><div class="ph"><div class="pt">NAYI UDAAN LIBRARY Info</div></div><div class="pb">
                            <div class="fg">
                                <div class="fgi full"><label>Library Name</label><input id="s-name" value="NAYI UDAAN LIBRARY"></div>
                                <div class="fgi"><label>Phone / WhatsApp</label><input id="s-phone" value="+91 97099 00158"></div>
                                <div class="fgi"><label>Email</label><input id="s-email" value="aryanraj0158@gmail.com"></div>
                                <div class="fgi full"><label>Address</label><input id="s-addr" value="New Bypass Road, Madhepura, Bihar - 852113"></div>
                                <div class="fgi"><label>Fine Per Day (₹)</label><input id="s-fine" value="5" type="number" min="0"></div>
                                <div class="fgi"><label>Max Issue Days</label><input id="s-days" value="14" type="number" min="1"></div>
                                <div class="fgi"><label>AC Seat Extra (₹)</label><input id="s-acfee" value="200" type="number" min="0"></div>
                                <div class="fgi"><label>WhatsApp Number</label><input id="s-wa" value="919709900158"></div>
                                <div class="fgi"><label>UPI ID for Payments</label><input id="s-upi" placeholder="e.g. 7282071620@okaxis" value="7282071620@okaxis"></div>
                            </div>
                            <div style="margin-top:14px;display:flex;gap:8px">
                                <button class="btn bp" onclick="saveSettings()"><span class="mi sm">save</span>Save Settings</button>
                                <button class="btn bd" data-action="reset_data" onclick="if(confirm('Reset all data?')){initData();toast('Reset!','wn')}"><span class="mi sm">restart_alt</span>Reset</button>
                            </div>
                        </div></div>
                </div>
                <!-- Biometric Device Panel in Settings -->
                <div class="panel" style="margin-top:14px">
                    <div class="ph">
                        <div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">fingerprint</span>Biometric Devices</div>
                        <button class="btn bg" style="font-size:11px" onclick="loadSettingsBio()"><span class="mi sm">refresh</span></button>
                    </div>
                    <div class="pb">
                        <!-- Fee Gate -->
                        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--br)">
                            <div>
                                <div style="font-size:13px;font-weight:700;color:var(--tx)">🔒 Fee Gate — Block overdue students</div>
                                <div style="font-size:11px;color:var(--tx3);margin-top:2px">Deny door access if student fee is overdue</div>
                            </div>
                            <label style="position:relative;display:inline-block;width:44px;height:24px;flex-shrink:0;cursor:pointer">
                                <input type="checkbox" id="settFeeGate" onchange="toggleFeeGate(this.checked)" style="opacity:0;width:0;height:0;position:absolute">
                                <span id="settFeeGateSlider" style="position:absolute;cursor:pointer;inset:0;background:#e2e8f0;border-radius:34px;transition:.3s"><span id="settFeeGateThumb" style="position:absolute;height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></span>
                            </label>
                        </div>
                        <!-- ADMS URL -->
                        <div style="padding:10px 0;border-bottom:1px solid var(--br)">
                            <div style="font-size:12px;font-weight:700;color:var(--tx2);margin-bottom:6px">📡 ADMS Server URL — paste this in your device</div>
                            <div style="display:flex;gap:7px">
                                <input id="settAdmsUrl" readonly style="flex:1;font-size:11px;font-family:var(--fm);background:var(--sf2)" value="">
                                <button class="btn bg" style="font-size:11px" onclick="navigator.clipboard?.writeText(document.getElementById('settAdmsUrl').value).then(()=>toast('Copied!','ok'))"><span class="mi sm">content_copy</span></button>
                            </div>
                        </div>
                        <!-- Device list -->
                        <div id="settBioDevices" style="margin-top:10px">
                            <div style="text-align:center;padding:16px;color:var(--tx3);font-size:12px">Click Refresh to load devices</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MY PROFILE -->
        <div class="page" id="page-myprofile">
            <div class="sec-hd"><div><div class="sec-t">My Profile</div><div class="sec-s">Your personal photo and account details</div></div></div>
            <div class="g2">
                <div>
                    <div class="panel" style="margin-bottom:14px">
                        <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">account_circle</span>Profile Photo</div></div>
                        <div class="pb">
                            <div style="display:flex;align-items:center;gap:18px">
                                <div style="position:relative;width:72px;height:72px;flex-shrink:0">
                                    <div id="dp-placeholder" style="width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--ac),var(--vi));display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700;color:#fff"><?= $staffInitials ?></div>
                                    <img id="dp-preview" src="" alt="" style="display:none;position:absolute;inset:0;width:72px;height:72px;border-radius:50%;object-fit:cover;border:3px solid var(--ac);box-shadow:0 2px 10px rgba(61,111,240,.25)">
                                </div>
                                <div style="flex:1">
                                    <div style="font-size:13px;font-weight:600;color:var(--tx);margin-bottom:2px"><?= $staffName ?></div>
                                    <div style="font-size:11px;color:var(--tx3);margin-bottom:10px"><?= $staffRole ?> · Upload your personal photo (JPG/PNG, max 2MB)</div>
                                    <div style="display:flex;align-items:center;gap:10px">
                                        <label style="cursor:pointer">
                                            <input type="file" id="dp-file-input" accept="image/jpeg,image/png,image/webp" style="display:none" onchange="uploadDP()">
                                            <span class="btn bp" style="pointer-events:none"><span class="mi sm">upload</span> Choose Photo</span>
                                        </label>
                                        <span id="dp-status" style="font-size:11px;color:var(--tx3)"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">lock</span>Security</div></div>
                        <div class="pb">
                            <div style="font-size:12px;color:var(--tx2);margin-bottom:10px">Keep your account secure by updating your password regularly.</div>
                            <button class="btn bp" onclick="openM('mChangePw')"><span class="mi sm">tune</span>Change Password</button>
                        </div>
                    </div>
                </div>
                <div>
                    <div class="panel">
                        <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">badge</span>Account Information</div></div>
                        <div class="pb" id="myProfileInfo" style="display:flex;flex-direction:column"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- HELP & SUPPORT -->
        <div class="page" id="page-help">
            <div class="sec-hd"><div><div class="sec-t">Help & Support</div><div class="sec-s">Guides, FAQs and ways to reach us</div></div></div>
            <div class="g2">
                <div>
                    <div class="panel" style="margin-bottom:14px">
                        <div class="pb">
                            <div class="srch-pill" style="width:100%">
                                <span class="mi">search</span>
                                <input id="helpSearchInp" placeholder="Search help articles…" oninput="filterHelpFaqs(this.value)">
                            </div>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="ph"><div class="pt">Frequently Asked Questions</div></div>
                        <div class="pb" id="helpFaqList" style="display:flex;flex-direction:column;gap:2px"></div>
                        <div id="helpFaqEmpty" style="display:none;text-align:center;padding:20px;color:var(--tx3);font-size:12px">No results — try a different search or contact support.</div>
                    </div>
                </div>
                <div>
                    <div class="panel" style="margin-bottom:14px">
                        <div class="ph"><div class="pt"><span class="mi sm" style="vertical-align:middle;margin-right:5px">support_agent</span>Contact Support</div></div>
                        <div class="pb" style="display:flex;flex-direction:column;gap:10px">
                            <div style="font-size:12px;color:var(--tx2);line-height:1.5">Can't find what you're looking for? Reach out and we'll help you directly.</div>
                            <button class="btn bwa" style="justify-content:center" onclick="contactSupportWA()"><span class="mi sm">chat</span>Chat on WhatsApp</button>
                            <button class="btn bg" style="justify-content:center" onclick="contactSupportEmail()"><span class="mi sm">mail</span>Email Support</button>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="ph"><div class="pt">Quick Links</div></div>
                        <div class="pb" style="display:flex;flex-direction:column;gap:1px">
                            <button class="act-item" style="width:100%" onclick="navTo('students')"><span class="mi sm">school</span>Manage Students</button>
                            <button class="act-item" style="width:100%" onclick="navTo('fees')"><span class="mi sm">payments</span>Fee Management</button>
                            <button class="act-item" style="width:100%" onclick="navTo('books')"><span class="mi sm">menu_book</span>Books Catalog</button>
                            <button class="act-item" style="width:100%" onclick="navTo('whatsapp')"><span class="mi sm">chat</span><span class="tb-lbl">WhatsApp</span></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
</div><!-- /main -->
<!-- MODALS -->
<!-- UPI PAYMENT LINK MODAL -->
<div class="mo" id="mUpiLink"><div class="md wide">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">payments</span>Send UPI Payment Link</div><button class="mc" onclick="closeM('mUpiLink')"><span class="mi sm">close</span></button></div>
        <div class="mb">
            <div id="upiStudentBar" style="display:flex;align-items:center;gap:12px;padding:14px;background:#f5f8ff;border:1.5px solid #dde5f7;border-radius:var(--r2);margin-bottom:14px">
                <div id="upiStuAv" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#fff;flex-shrink:0;background:var(--ac)"></div>
                <div style="flex:1"><div id="upiStuName" style="font-weight:700;font-size:13px;color:var(--tx)"></div><div id="upiStuMeta" style="font-size:11px;color:var(--tx3);font-family:var(--fm)"></div></div>
                <div style="text-align:right"><div style="font-size:10px;color:var(--tx3)">Amount Due</div><div id="upiAmtShow" style="font-size:22px;font-weight:800;color:var(--ac);font-family:var(--fm)"></div></div>
            </div>
            <div style="display:flex;align-items:center;gap:10px;padding:12px 14px;background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:var(--r2);margin-bottom:14px">
                <span style="font-size:18px">💳</span>
                <div><div style="font-size:10px;color:var(--tx3);font-weight:600;text-transform:uppercase;letter-spacing:.5px">Paying to UPI ID</div><div id="upiIdShow" style="font-size:14px;font-weight:700;color:#166534;font-family:var(--fm)"></div></div>
            </div>
            <div id="upiLoading" style="text-align:center;padding:24px;color:var(--tx3);font-size:13px"><span class="mi" style="font-size:28px;color:var(--ac)">hourglass_top</span><br><br>Generating payment link…</div>
            <div id="upiResult" style="display:none">
                <div style="margin-bottom:12px"><div style="font-size:11px;font-weight:600;color:var(--tx2);margin-bottom:6px">Payment Link (share with student)</div>
                    <div style="display:flex;gap:8px"><input id="upiLinkVal" readonly style="flex:1;font-size:11px;font-family:var(--fm);background:var(--sf2);color:var(--tx)" onclick="this.select()"><button class="btn bg" style="font-size:11px;flex-shrink:0" onclick="copyUpiLink()"><span class="mi sm">content_copy</span> Copy</button></div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px">
                    <button class="btn bwa" style="font-size:13px;padding:12px" onclick="upiSendWA()">💬 Send via WhatsApp</button>
                    <button class="btn bg" style="font-size:13px;padding:12px" onclick="copyUpiLink()"><span class="mi sm">content_copy</span> Copy Link</button>
                </div>
                <div style="padding:10px 14px;background:rgba(61,111,240,.06);border-radius:var(--r2);border:1px solid rgba(61,111,240,.12);font-size:11px;color:var(--tx3)">💡 Student opens the link, sees a QR code and UPI app buttons, pays directly.</div>
            </div>
        </div>
        <div class="mf"><button class="btn bg" onclick="closeM('mUpiLink')">Close</button></div>
    </div></div>

<!-- Student QR Code Modal -->
<div class="mo" id="mStudentQR"><div class="md" style="max-width:400px">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">qr_code</span>Student QR Code</div><button class="mc" onclick="closeM('mStudentQR')"><span class="mi sm">close</span></button></div>
        <div class="mb" style="text-align:center;padding:20px">
            <div id="qrModalStudentInfo" style="margin-bottom:16px"></div>
            <div style="background:#fff;border-radius:14px;padding:14px;display:inline-block;box-shadow:0 4px 20px rgba(0,0,0,.1);margin-bottom:14px">
                <div id="adminQRCode" style="width:200px;height:200px"></div>
            </div>
            <div style="font-size:11px;color:var(--tx3);margin-bottom:14px" id="qrModalExpiry"></div>
            <div style="background:var(--c-blue);border:1px solid var(--cb);border-radius:10px;padding:11px;font-size:12px;color:var(--tx2);margin-bottom:14px;text-align:left">
                📱 <strong>Student scans this QR</strong> at library entry to mark attendance.<br>
                First scan = <span style="color:var(--em);font-weight:600">Check-In</span> · Second scan = <span style="color:var(--sk);font-weight:600">Check-Out</span>
            </div>
            <div style="display:flex;gap:8px;justify-content:center">
                <button class="btn bp" onclick="regenerateQR()"><span class="mi sm">refresh</span> Regenerate</button>
                <a id="qrStudentAppLink" href="student_app.php" target="_blank" class="btn bg"><span class="mi sm">open_in_new</span> Student App</a>
            </div>
        </div>
    </div></div>

<div class="mo" id="mEnroll"><div class="md wide">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">person_add</span>Enroll New Student</div><button class="mc" onclick="closeM('mEnroll')"><span class="mi sm">close</span></button></div>
        <div class="mb">
            <div class="sdiv">Personal Info</div>
            <div class="grid grid-cols-2 gap-md">
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">First Name *</label><input id="en-fn" placeholder="Rahul" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Last Name *</label><input id="en-ln" placeholder="Kumar" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Phone *</label><input id="en-ph" placeholder="+91 98765 43210" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Email</label><input id="en-em" placeholder="email@example.com" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs col-span-2"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Address</label><input id="en-ad" placeholder="Full address…" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Course / Exam</label><input id="en-co" placeholder="UPSC / JEE" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Join Date</label><input id="en-dt" type="date" oninput="calcEnrollDueDate()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Duration (Months)</label><select id="en-dur" onchange="calcEnrollDueDate()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option value="1">1 Month</option><option value="2">2 Months</option><option value="3">3 Months</option><option value="6">6 Months</option><option value="12">12 Months</option></select></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Due Date <span class="normal-case tracking-normal text-outline">(auto)</span></label><input id="en-due" type="date" class="bg-primary-container/10 border border-primary-container/30 rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none"></div>
            </div>
            <div class="sdiv" style="margin-top:14px">Batch & Seat</div>
            <div class="grid grid-cols-2 gap-md">
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Batch *</label><select id="en-bt" onchange="calcEnrollFee()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option value="">-- Select --</option></select></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Seat Type *</label><select id="en-ac" onchange="calcEnrollFee()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option value="non-ac">Non-AC (Standard)</option><option value="ac">AC (Premium)</option></select></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Seat Number</label><select id="en-st" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option value="">-- Select Batch First --</option></select></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Base Fee (₹/month)</label><input id="en-fe" type="number" readonly class="bg-primary-container/10 border border-primary-container/30 rounded-lg px-sm py-[8px] font-body-md text-body-md font-bold text-on-surface outline-none cursor-default"></div>
            </div>
            <div class="sdiv" style="margin-top:14px">🎁 Discount (Optional)</div>
            <div class="grid grid-cols-2 gap-md">
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Discount Type</label><select id="en-disc-type" onchange="calcEnrollFee()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option value="none">No Discount</option><option value="flat">Flat Amount (₹)</option><option value="percent">Percentage (%)</option></select></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Discount Value</label><input id="en-disc-val" type="number" placeholder="0" oninput="calcEnrollFee()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Discount Reason</label><input id="en-disc-reason" placeholder="e.g. Early bird, Sibling" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline"></div>
                <div class="flex flex-col gap-xxs"><label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Net Fee (₹/month)</label><input id="en-net-fe" type="number" readonly class="bg-primary-container/10 border border-primary-container/30 rounded-lg px-sm py-[8px] font-body-md text-body-md font-bold text-emerald-600 outline-none cursor-default"></div>
            </div>
            <div id="en-fee-note" class="hidden mt-sm text-body-sm px-md py-sm rounded-lg border" style="background:rgba(74,124,111,.08);border-color:rgba(74,124,111,.2)"></div>
            <label class="mt-md flex items-center justify-between gap-sm cursor-pointer rounded-xl border px-md py-sm" style="background:rgba(37,211,102,.06);border-color:rgba(37,211,102,.25)">
                <span class="flex items-center gap-sm text-body-sm text-on-surface-variant">💬 Send WhatsApp welcome message after enrollment</span>
                <span class="toggle-wrap" style="flex-shrink:0"><input type="checkbox" id="en-wa" class="toggle-inp" checked><span class="toggle-sl"></span></span>
            </label>
        </div>
        <div class="mf"><button class="btn bg" onclick="closeM('mEnroll')">Cancel</button><button class="btn bp" onclick="enrollStudent()">Enroll Student</button></div>
    </div></div>

<div class="mo" id="mCollectFee"><div class="md wide">
    <div class="mh">
        <div class="mt flex items-center gap-xs"><span class="mi sm fill text-tertiary">payments</span><span>Collect Fee</span></div>
        <button class="mc" onclick="closeM('mCollectFee')"><span class="mi sm">close</span></button>
    </div>
    <div class="mb">

        <!-- Student & Month -->
        <div class="bg-primary-container/5 border border-primary-container/20 rounded-xl p-md mb-md">
            <div class="font-label-sm text-label-sm font-bold text-on-surface-variant uppercase tracking-widest mb-sm">Student Details</div>
            <div class="grid grid-cols-2 gap-md">
                <div class="flex flex-col gap-xxs col-span-2">
                    <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Student <span class="text-error">*</span></label>
                    <select id="cf-stu" onchange="cfLoadStudent()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option value="">-- Select --</option></select>
                </div>
                <div class="flex flex-col gap-xxs">
                    <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Month</label>
                    <input id="cf-mo" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft">
                </div>
                <div class="flex flex-col gap-xxs">
                    <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Net Fee (₹)</label>
                    <input id="cf-tot" type="number" readonly class="bg-primary-container/10 border border-primary-container/30 rounded-lg px-sm py-[8px] font-body-md text-body-md font-bold text-primary outline-none cursor-default">
                </div>
            </div>
        </div>

        <!-- Status info (multi-shift / partial alert — injected by cfLoadStudent) -->
        <div id="cf-status-info" class="hidden mb-md"></div>

        <!-- Payment Details -->
        <div class="bg-tertiary/5 border border-tertiary/20 rounded-xl p-md mb-md">
            <div class="font-label-sm text-label-sm font-bold text-on-surface-variant uppercase tracking-widest mb-sm">Payment Details</div>
            <div class="flex flex-col gap-xxs mb-md">
                <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Payment Mode</label>
                <select id="cf-mode" onchange="toggleSplit()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer">
                    <option value="cash">💵 Cash</option>
                    <option value="upi">📱 UPI</option>
                    <option value="neft">🏦 NEFT</option>
                    <option value="cheque">📄 Cheque</option>
                    <option value="split">✂ Split (UPI + Cash)</option>
                    <option value="split2">✂ Split (2 Custom)</option>
                </select>
            </div>

            <!-- Normal payment -->
            <div id="payNormal" class="grid grid-cols-2 gap-md">
                <div class="flex flex-col gap-xxs">
                    <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Amount Paying (₹)</label>
                    <input id="cf-amt" type="number" placeholder="0" oninput="cfCalcBalance()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline">
                </div>
                <div class="flex flex-col gap-xxs">
                    <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Transaction Ref</label>
                    <input id="cf-ref" placeholder="Auto-generated" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline">
                </div>
                <div class="flex flex-col gap-xxs" id="cf-disc-wrap">
                    <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">One-time Discount (₹) <span class="font-label-sm text-label-sm text-outline normal-case tracking-normal">optional</span></label>
                    <input id="cf-disc" type="number" placeholder="0" min="0" oninput="cfCalcBalance()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline">
                </div>
                <div class="flex flex-col gap-xxs">
                    <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Payment Date</label>
                    <input id="cf-paid-date" type="date" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft">
                </div>
            </div>

            <!-- Split payment -->
            <div id="paySplit" class="hidden">
                <div class="grid grid-cols-2 gap-md">
                    <div class="flex flex-col gap-xxs">
                        <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Mode 1</label>
                        <select id="cf-m1" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option>Cash</option><option>UPI</option><option>NEFT</option></select>
                    </div>
                    <div class="flex flex-col gap-xxs">
                        <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Amount 1 (₹)</label>
                        <input id="cf-a1" type="number" placeholder="0" oninput="calcSplitRem()" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline">
                    </div>
                    <div class="flex flex-col gap-xxs">
                        <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Mode 2</label>
                        <select id="cf-m2" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft cursor-pointer"><option>UPI</option><option>Cash</option><option>NEFT</option></select>
                    </div>
                    <div class="flex flex-col gap-xxs">
                        <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Amount 2 (₹)</label>
                        <input id="cf-a2" type="number" placeholder="0" readonly class="bg-surface-container rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface border border-outline-variant outline-none cursor-default">
                    </div>
                </div>
                <div id="splitNote" class="mt-xs font-label-md text-label-md text-on-surface-variant px-md py-sm bg-primary-container/5 border border-primary-container/20 rounded-lg"></div>
            </div>
        </div>

        <!-- Balance note (injected by cfCalcBalance) -->
        <div id="cf-balance-note" class="hidden mb-md"></div>

        <!-- Remarks & WhatsApp -->
        <div class="bg-surface-container-low border border-outline-variant rounded-xl p-md">
            <div class="flex flex-col gap-xxs mb-sm">
                <label class="font-label-sm text-label-sm font-semibold text-on-surface-variant uppercase tracking-wider">Remarks</label>
                <input id="cf-rem" placeholder="Optional…" class="bg-surface border border-outline-variant rounded-lg px-sm py-[8px] font-body-md text-body-md text-on-surface outline-none focus:border-primary transition-soft placeholder:text-outline">
            </div>
            <label class="flex items-center gap-md px-md py-sm rounded-lg border border-[#dcfce7] bg-[#f0fdf4] cursor-pointer hover:border-tertiary transition-soft">
                <input type="checkbox" id="cf-wa" checked class="w-4 h-4 rounded accent-[#16a34a] cursor-pointer">
                <span class="font-label-md text-label-md text-on-surface">💬 Send payment receipt via WhatsApp</span>
            </label>
        </div>
    </div>
    <div class="mf">
        <button class="btn bg" onclick="closeM('mCollectFee')">Cancel</button>
        <button class="btn bp" onclick="collectFee()"><span class="mi sm">payments</span> Collect</button>
    </div>
</div></div>


<div class="mo" id="mAddBatch"><div class="md">
        <div class="mh"><div class="mt" id="mAddBatchTitle">Add New Batch</div><button class="mc" onclick="closeM('mAddBatch')"><span class="mi sm">close</span></button></div>
        <div class="mb"><div class="fg">
                <div class="fgi full"><label>Batch Name *</label><input id="ab-nm" placeholder="Morning Batch"></div>
                <div class="fgi"><label>Start Time *</label><input id="ab-st" type="time" value="08:00"></div>
                <div class="fgi"><label>End Time *</label><input id="ab-et" type="time" value="12:00"></div>
                <div class="fgi"><label>Total Seats *</label><input id="ab-ts" type="number" placeholder="80" min="1"></div>
                <div class="fgi"><label>Base Fee (₹/month) *</label><input id="ab-fe" type="number" placeholder="1200"></div>
                <div class="fgi"><label>AC Extra Fee (₹)</label><input id="ab-ac" type="number" placeholder="200" value="200"></div>
            </div></div>
        <div class="mf"><button class="btn bg" onclick="closeM('mAddBatch')">Cancel</button><button class="btn bp" id="batchSaveBtn" onclick="saveBatch()">Add Batch</button></div>
    </div></div>

<div class="mo" id="mIssueBook"><div class="md">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">upload</span>Issue Book</div><button class="mc" onclick="closeM('mIssueBook')"><span class="mi sm">close</span></button></div>
        <div class="mb"><div class="fg">
                <div class="fgi full"><label>Student *</label><select id="ib-stu"><option value="">-- Select --</option></select></div>
                <div class="fgi full"><label>Book *</label><select id="ib-bk"><option value="">-- Select --</option></select></div>
                <div class="fgi"><label>Issue Date</label><input id="ib-id" type="date"></div>
                <div class="fgi"><label>Due Date</label><input id="ib-dd" type="date" readonly></div>
            </div></div>
        <div class="mf"><button class="btn bg" onclick="closeM('mIssueBook')">Cancel</button><button class="btn bp" onclick="issueBook()">Issue</button></div>
    </div></div>

<div class="mo" id="mReturnBook"><div class="md">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">download</span>Return Book</div><button class="mc" onclick="closeM('mReturnBook')"><span class="mi sm">close</span></button></div>
        <div class="mb"><div class="fg">
                <div class="fgi full"><label>Transaction *</label><select id="rb-tx" onchange="calcFine()"><option value="">-- Select --</option></select></div>
                <div class="fgi"><label>Return Date</label><input id="rb-dt" type="date"></div>
                <div class="fgi"><label>Fine (₹)</label><input id="rb-fn" type="number" value="0" readonly style="background:var(--sf3)"></div>
                <div class="fgi full"><label>Condition</label><select id="rb-cd"><option>Good</option><option>Damaged</option><option>Lost</option></select></div>
            </div>
            <div id="rb-note" style="display:none;margin-top:8px;padding:8px 10px;background:rgba(192,68,79,.07);border:1px solid rgba(192,68,79,.2);border-radius:var(--r2);font-size:11px;color:var(--ro)"></div>
        </div>
        <div class="mf"><button class="btn bg" onclick="closeM('mReturnBook')">Cancel</button><button class="btn bp" onclick="returnBook()">Return</button></div>
    </div></div>

<div class="mo" id="mAddBook"><div class="md">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">menu_book</span>Add Book</div><button class="mc" onclick="closeM('mAddBook')"><span class="mi sm">close</span></button></div>
        <div class="mb"><div class="fg">
                <div class="fgi full"><label>Title *</label><input id="bk-tl" placeholder="Atomic Habits"></div>
                <div class="fgi"><label>Author *</label><input id="bk-au"></div><div class="fgi"><label>ISBN</label><input id="bk-is"></div>
                <div class="fgi"><label>Category</label><select id="bk-ca"><option>Self-Help</option><option>Academic</option><option>Fiction</option><option>Science</option></select></div>
                <div class="fgi"><label>Copies *</label><input id="bk-cp" type="number"></div><div class="fgi"><label>Shelf</label><input id="bk-sh"></div>
            </div></div>
        <div class="mf"><button class="btn bg" onclick="closeM('mAddBook')">Cancel</button><button class="btn bp" onclick="addBook()">Add</button></div>
    </div></div>

<div class="mo" id="mExpense"><div class="md">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">account_balance_wallet</span>Add Expense</div><button class="mc" onclick="closeM('mExpense')"><span class="mi sm">close</span></button></div>
        <div class="mb"><div class="fg">
                <div class="fgi full"><label>Name *</label><input id="ex-nm" placeholder="Electricity Bill"></div>
                <div class="fgi"><label>Amount (₹) *</label><input id="ex-am" type="number"></div>
                <div class="fgi"><label>Category</label><select id="ex-ca"><option>Utilities</option><option>Staff</option><option>Maintenance</option><option>Supplies</option><option>Books</option><option>Other</option></select></div>
                <div class="fgi"><label>Date</label><input id="ex-dt" type="date"></div>
                <div class="fgi full"><label>Notes</label><input id="ex-nt" placeholder="Optional…"></div>
            </div></div>
        <div class="mf"><button class="btn bg" onclick="closeM('mExpense')">Cancel</button><button class="btn bp" onclick="addExp()">Add</button></div>
    </div></div>

<div class="mo" id="mAllocSeat"><div class="md">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">event_seat</span>Allocate Seat</div><button class="mc" onclick="closeM('mAllocSeat')"><span class="mi sm">close</span></button></div>
        <div class="mb"><div class="fg">
                <div class="fgi full"><label>Student *</label><select id="as-stu"><option value="">-- Select --</option></select></div>
                <div class="fgi"><label>Batch *</label><select id="as-bt" onchange="populateAllocSeats()"><option value="">-- Select --</option></select></div>
                <div class="fgi"><label>Seat Number *</label><select id="as-st"><option value="">-- Select Batch First --</option></select></div>
            </div></div>
        <div class="mf"><button class="btn bg" onclick="closeM('mAllocSeat')">Cancel</button><button class="btn bp" onclick="allocSeat()">Allocate</button></div>
    </div></div>

<div class="mo" id="mAddStaff"><div class="md wide">
        <div class="mh"><div class="mt" id="staffModalTitle">Add Staff</div><button class="mc" onclick="closeM('mAddStaff')"><span class="mi sm">close</span></button></div>
        <div class="mb">
            <div class="fg">
                <div class="fgi"><label>Full Name *</label><input id="sf-nm"></div>
                <div class="fgi"><label>Role *</label><select id="sf-rl" onchange="setDefaultPerms()"><option value="librarian">Librarian</option><option value="accountant">Accountant</option><option value="receptionist">Receptionist</option><option value="admin">Admin</option></select></div>
                <div class="fgi"><label>Email *</label><input id="sf-em"></div>
                <div class="fgi"><label>Phone</label><input id="sf-ph"></div>
                <div class="fgi"><label>Username</label><input id="sf-un"></div>
                <div class="fgi"><label>Password</label><input id="sf-pw" type="password"></div>
            </div>
            <div class="sdiv" style="margin-top:14px">Permissions</div>
            <div id="permList"></div>
        </div>
        <div class="mf"><button class="btn bg" onclick="closeM('mAddStaff')">Cancel</button><button class="btn bp" id="staffSaveBtn" onclick="saveStaff()">Add Staff</button></div>
    </div></div>

<div class="mo" id="mGenInv"><div class="md">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">receipt_long</span>Generate Invoice</div><button class="mc" onclick="closeM('mGenInv')"><span class="mi sm">close</span></button></div>
        <div class="mb"><div class="fg">
                <div class="fgi full"><label>Student *</label><select id="gi-stu" onchange="autoFillInv()"><option value="">-- Select --</option></select></div>
                <div class="fgi"><label>Type</label><select id="gi-tp"><option value="fee">Monthly Fee</option><option value="fine">Book Fine</option><option value="other">Other</option></select></div>
                <div class="fgi"><label>Amount (₹)</label><input id="gi-am" type="number"></div>
                <div class="fgi full"><label>Period</label><input id="gi-mo" value="March 2026"></div>
            </div></div>
        <div class="mf"><button class="btn bg" onclick="closeM('mGenInv')">Cancel</button><button class="btn bp" onclick="genInvoice()">Generate</button></div>
    </div></div>

<!-- WhatsApp Quick Send Modal -->
<!-- STUDENT PROFILE MODAL -->
<div class="mo" id="mStudentProfile"><div class="md lg">
        <div class="mh" style="border-bottom:none;padding-bottom:0;position:relative;z-index:10">
            <div></div>
            <div style="display:flex;align-items:center;gap:7px">
                <button class="sp-edit-toggle" id="spEditToggle" onclick="toggleProfileEdit()">✏ Edit</button>
                <button class="mc" onclick="closeM('mStudentProfile')"><span class="mi sm">close</span></button>
            </div>
        </div>
        <div class="sp-header" id="spHeader">
            <div class="sp-name" id="spHeaderName">Student Name</div>
            <div class="sp-id" id="spHeaderId">#STU-001</div>
            <div class="sp-av-wrap"><div class="sp-av" id="spAv" style="background:var(--ac)">AB</div></div>
        </div>
        <div class="sp-body">

            <!-- Left banner — hidden unless student has left -->
            <div class="sp-left-banner" id="spLeftBanner">
                <span style="font-size:18px">🚪</span>
                <div>
                    <div style="font-weight:700;font-size:12px">Student Left</div>
                    <div id="spLeftInfo" style="font-size:11px;margin-top:1px;color:#be123c"></div>
                </div>
            </div>

            <!-- Fee status bar + balance pill -->
            <div style="padding:12px 14px;background:var(--sf2);border-radius:var(--r2);border:1px solid var(--br);margin-bottom:14px">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
                    <span id="spFeeTag" class="tag tpn">⏳ Pending</span>
                    <span id="spBalancePill" class="sp-balance-pill due">₹0 pending</span>
                </div>
                <div style="display:flex;justify-content:space-between;font-size:10px;color:var(--tx3);font-family:var(--fm);margin-bottom:4px">
                    <span id="spPaidLbl">Paid ₹0</span>
                    <span id="spDueLbl">Due ₹0</span>
                </div>
                <div class="sp-fee-bar"><div class="sp-fee-fill" id="spFeeFill" style="width:0%"></div></div>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px">
                    <div style="font-size:11px;color:var(--tx3)">Net Fee: <strong id="spNetFee" style="color:var(--tx)">₹0</strong></div>
                    <div style="font-size:11px;color:var(--tx3)">Last paid: <strong id="spLastPaid" style="color:var(--ac)">—</strong></div>
                </div>
            </div>

            <!-- Seat & Batch -->
            <div class="sp-section">📍 Placement</div>
            <div class="sp-grid" style="margin-bottom:14px">
                <div class="sp-field">
                    <div class="sp-label">Batch</div>
                    <div id="spBatchDisp"></div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Seat Number</div>
                    <div id="spSeatDisp">
                        <span class="sp-seat-chip" id="spSeatChip" onclick="openAllocFromProfile()"><span class="mi sm">event_seat</span><span id="spSeatNum">—</span></span>
                    </div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Seat Type</div>
                    <div id="spSeatTypeDisp"></div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Join Date</div>
                    <div id="spJoinDate" class="sp-val">—</div>
                </div>
            </div>

            <!-- Biometric & Gate -->
            <div class="sp-section">🔐 Biometric &amp; Gate</div>
            <div class="sp-grid" style="margin-bottom:14px">
                <div class="sp-field">
                    <div class="sp-label">Device Employee No.</div>
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                        <span id="spDevNoTxt" class="sp-val">—</span>
                        <button type="button" class="btn bg" style="font-size:10.5px;padding:3px 8px" onclick="spDevNoEditOpen()">Edit</button>
                    </div>
                    <div id="spDevNoBox" style="display:none;margin-top:6px;gap:6px;align-items:center;flex-wrap:wrap">
                        <input id="spDevNoInput" maxlength="32" style="width:120px;font-size:12px" placeholder="e.g. 5">
                        <button type="button" class="btn bp" style="font-size:11px" onclick="spDevNoSave()">Save</button>
                        <button type="button" class="btn bg" style="font-size:11px" onclick="spDevNoEditClose()">Cancel</button>
                    </div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Gate Status</div>
                    <div><span id="spGate" class="tag tpd">—</span></div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Biometric Today</div>
                    <div id="spBioToday" class="sp-val">—</div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Last Punch</div>
                    <div id="spBioLast" class="sp-val">—</div>
                </div>
            </div>

            <!-- Personal Info -->
            <div class="sp-section">👤 Personal Details</div>
            <div class="sp-grid" style="margin-bottom:14px">
                <div class="sp-field">
                    <div class="sp-label">First Name</div>
                    <div id="spFname" class="sp-val" contenteditable="false">—</div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Last Name</div>
                    <div id="spLname" class="sp-val" contenteditable="false">—</div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Phone / WhatsApp</div>
                    <div id="spPhone" class="sp-val" contenteditable="false">—</div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Email</div>
                    <div id="spEmail" class="sp-val" contenteditable="false">—</div>
                </div>
                <div class="sp-field full">
                    <div class="sp-label">Course / Subject</div>
                    <div id="spCourse" class="sp-val" contenteditable="false">—</div>
                </div>
                <div class="sp-field full">
                    <div class="sp-label">Address</div>
                    <div id="spAddr" class="sp-val" contenteditable="false">—</div>
                </div>
            </div>

            <!-- Fee Details -->
            <div class="sp-section"><span class="mi sm" style="vertical-align:middle;margin-right:5px">payments</span>Fee Details</div>
            <div class="sp-grid" style="margin-bottom:14px">
                <div class="sp-field">
                    <div class="sp-label">Base Fee</div>
                    <div id="spBaseFee" class="sp-val">—</div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Discount</div>
                    <div id="spDiscount" class="sp-val">—</div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Paid Amount</div>
                    <div id="spPaidAmt" class="sp-val">—</div>
                </div>
                <div class="sp-field">
                    <div class="sp-label">Due Date</div>
                    <div id="spDueDate" class="sp-val">—</div>
                </div>
            </div>

            <!-- Payment History -->
            <div class="sp-section"><span class="mi sm" style="vertical-align:middle;margin-right:5px">receipt_long</span>Payment History</div>
            <div id="spPayHistory" style="margin-bottom:14px">
                <div style="text-align:center;padding:14px;color:var(--tx3);font-size:12px">No payment records</div>
            </div>

            <!-- Quick Actions -->
            <div class="sp-section">⚡ Quick Actions</div>
            <div class="sp-actions-primary">
                <button class="btn bp" data-action="collect_fee" style="font-size:12px;padding:7px 14px" id="spCollectBtn"><span class="mi sm">payments</span>Collect Fee</button>
                <button class="btn bwa" style="font-size:12px;padding:7px 14px" id="spWaBtn">💬 WhatsApp</button>
                <button class="btn bg" style="font-size:12px;padding:7px 14px;color:var(--ac);border-color:var(--ac)" id="spUpiBtn">📱 UPI Link</button>
            </div>
            <div class="sp-actions-secondary">
                <button class="btn bg" style="font-size:11px" onclick="openAllocFromProfile()"><span class="mi sm">event_seat</span>Change Seat</button>
                <button class="btn bg" style="font-size:11px;color:var(--ro);border-color:var(--ro)" id="spMarkLeftBtn"><span class="mi sm">logout</span>Mark Left</button>
                <button class="btn bd" data-action="delete_student" style="font-size:11px" id="spDelBtn">🗑 Remove</button>
            </div>
        </div>
        <div class="mf" id="spSaveFooter" style="display:none">
            <button class="btn bg" onclick="cancelProfileEdit()">Cancel</button>
            <button class="btn bp" onclick="saveProfileEdit()">💾 Save Changes</button>
        </div>
    </div></div>

<!-- WHATSAPP QR CONNECT MODAL -->
<div class="mo" id="mWaQR"><div class="md">
        <div class="mh"><div class="mt">📱 Connect WhatsApp</div><button class="mc" onclick="closeM('mWaQR')"><span class="mi sm">close</span></button></div>
        <div class="mb">
            <div style="display:flex;gap:16px;align-items:flex-start">
                <div style="flex-shrink:0">
                    <div class="wa-qr-box" onclick="refreshWaQR()" id="waQRBox">
                        <div class="wa-qr-img" id="waQRImg">
                            <canvas id="waQRCanvas" width="150" height="150"></canvas>
                        </div>
                        <div style="font-size:10px;color:var(--tx3);font-family:var(--fm)" id="waQRStatus">Tap to refresh</div>
                    </div>
                    <div style="display:flex;justify-content:center;margin-top:8px">
                        <div class="wa-conn-badge wa-conn-no" id="waConnBadge">● Disconnected</div>
                    </div>
                </div>
                <div style="flex:1">
                    <div style="font-weight:600;font-size:13px;margin-bottom:8px;color:var(--tx)">Scan to Connect</div>
                    <div style="font-size:11px;color:var(--tx3);margin-bottom:14px">Link your WhatsApp to send messages directly from the ERP without switching apps.</div>
                    <div class="wa-steps">
                        <div class="wa-step"><div class="wa-step-n">1</div><span>Open <strong>WhatsApp</strong> on your phone</span></div>
                        <div class="wa-step"><div class="wa-step-n">2</div><span>Tap <strong>Menu (⋮)</strong> → <strong>Linked Devices</strong></span></div>
                        <div class="wa-step"><div class="wa-step-n">3</div><span>Tap <strong>Link a Device</strong></span></div>
                        <div class="wa-step"><div class="wa-step-n">4</div><span>Point your camera at the <strong>QR code</strong></span></div>
                    </div>
                    <div style="margin-top:14px;padding:10px 12px;background:rgba(37,211,102,.07);border:1px solid rgba(37,211,102,.2);border-radius:var(--r2)">
                        <div style="font-size:11px;font-weight:600;color:var(--wa2);margin-bottom:4px">📌 Note</div>
                        <div style="font-size:11px;color:var(--tx2)">WhatsApp Web QR requires a backend service. In standalone mode, messages open in WhatsApp Web automatically.</div>
                    </div>
                    <div style="margin-top:12px">
                        <div style="font-size:10px;color:var(--tx3);margin-bottom:6px;font-family:var(--fm)">WHATSAPP NUMBER</div>
                        <div style="display:flex;gap:7px">
                            <input id="waConnNum" placeholder="+91 XXXXXXXXXX" style="flex:1;font-size:12px" value="">
                            <button class="btn bwa" style="font-size:11px" onclick="saveWaNumber()">Save</button>
                        </div>
                    </div>
                </div>
            </div>
            <div style="margin-top:14px;border-top:1px solid var(--br);padding-top:12px">
                <div style="font-size:10px;color:var(--tx3);font-family:var(--fm);margin-bottom:8px">CONNECTION STATUS</div>
                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <div class="sp-stat" style="flex:1"><span class="sp-stat-ic">📱</span><div><div style="font-size:11px;font-weight:600">WhatsApp Web</div><div style="font-size:10px;color:var(--wa2)">Opens automatically</div></div></div>
                    <div class="sp-stat" style="flex:1"><span class="sp-stat-ic">✅</span><div><div style="font-size:11px;font-weight:600">Messages Sent</div><div style="font-size:10px;color:var(--tx3)" id="waConnMsgCount">0 messages this session</div></div></div>
                </div>
            </div>
        </div>
        <div class="mf">
            <button class="btn bg" onclick="closeM('mWaQR')">Close</button>
            <button class="btn bwa" onclick="testWaConnection()"><span class="mi sm">chat</span>Test Message</button>
        </div>
    </div></div>

<div class="mo" id="mWaSend"><div class="md">
        <div class="mh"><div class="mt">💬 Send WhatsApp</div><button class="mc" onclick="closeM('mWaSend')"><span class="mi sm">close</span></button></div>
        <div class="mb">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;padding:10px 13px;background:rgba(37,211,102,.08);border-radius:var(--r2);border:1px solid rgba(37,211,102,.2)">
                <div><span class="mi xl" style="color:var(--wa)">chat</span></div>
                <div><div style="font-weight:600;font-size:13px" id="waSendTo">Student Name</div><div style="font-size:11px;color:var(--tx3)" id="waSendPhone">+91 XXXXXXXXXX</div></div>
            </div>
            <div class="fgi" style="margin-bottom:12px"><label>Message</label><textarea id="waSendMsg" rows="7" style="font-size:12px;line-height:1.6"></textarea></div>
            <div class="wa-preview" id="waSendPreview" style="font-size:11.5px"></div>
        </div>
        <div class="mf">
            <button class="btn bg" onclick="closeM('mWaSend')">Cancel</button>
            <button class="btn bg" onclick="waCopyModal()" style="font-size:11px"><span class="mi sm">content_copy</span>Copy</button>
            <button class="btn bwa" onclick="waOpenLink()" id="waOpenBtn">💬 Open WhatsApp</button>
        </div>
    </div></div>

<!-- CHANGE PASSWORD MODAL -->
<div class="mo" id="mChangePw"><div class="md">
        <div class="mh"><div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">lock_reset</span>Change Password</div><button class="mc" onclick="closeM('mChangePw')"><span class="mi sm">close</span></button></div>
        <div class="mb">
            <div class="fgi" style="margin-bottom:12px"><label>Current Password</label><input type="password" id="cp-cur" placeholder="Enter current password"></div>
            <div class="fgi" style="margin-bottom:12px"><label>New Password</label><input type="password" id="cp-new" placeholder="Min 6 characters"></div>
            <div class="fgi"><label>Confirm New Password</label><input type="password" id="cp-cf" placeholder="Repeat new password"></div>
        </div>
        <div class="mf"><button class="btn bg" onclick="closeM('mChangePw')">Cancel</button><button class="btn bp" onclick="doChangePassword()">Update Password</button></div>
    </div></div>

<!-- RENEWAL MODAL -->
<div class="rw-menu" id="rwMenu" role="menu"></div>
<div class="mo" id="mHold"><div class="md" style="max-width:560px">
    <div class="mh">
        <div style="min-width:0">
            <div class="rw-chip" id="hdSeatChip">Seat</div>
            <div class="mt" style="margin-top:6px">Extend Seat Hold</div>
            <div class="rw-kpi-note" style="margin-top:2px;white-space:normal">Extend soft-hold duration to keep the seat reserved before auto-release.</div>
        </div>
        <button class="mc" onclick="closeM('mHold')"><span class="mi sm">close</span></button>
    </div>
    <div class="mb" id="hdBody"></div>
    <div class="mf"><button class="btn bg" onclick="closeM('mHold')">Cancel</button><button class="btn bp" id="hdConfirm" onclick="renConfirmHold()"><span class="mi sm">check</span> Confirm Extension</button></div>
</div></div>
<div class="mo" id="mRelease"><div class="md rl-md" role="dialog" aria-label="Release seat">
    <div class="rl-hd"><span class="rl-ico"><span class="mi">warning</span></span>
        <div style="min-width:0;flex:1"><span class="rl-chip" id="rlChip">SEAT</span><div class="rl-t" id="rlTitle">Release Seat?</div><div class="rl-s">Free up this batch slot for new admissions and update access logs.</div></div>
        <button class="rl-x" onclick="relClose()" aria-label="Close"><span class="mi sm">close</span></button></div>
    <div class="rl-bd" id="rlBody"></div>
    <div class="rl-ft"><button type="button" class="rl-cancel" onclick="relClose()">Cancel</button><button type="button" class="rl-go" onclick="renConfirmRelease()"><span class="mi">lock</span> Confirm Release Seat</button></div>
</div></div>
<div class="mo" id="mReactivate"><div class="md cf-md" role="dialog" aria-label="Collect fee and reactivate seat">
    <div class="cf-hd"><span class="cf-ico"><span class="mi">currency_rupee</span></span>
        <div style="min-width:0;flex:1"><div class="cf-chips" id="cfChips"></div><div class="cf-t" id="cfTitle">Collect Fee &amp; Reactivate Seat</div><div class="cf-s" id="cfSub">Record renewal payment, confirm cycle dates &amp; restore active seat status</div></div>
        <button class="cf-x" onclick="rcClose()" aria-label="Close"><span class="mi sm">close</span></button></div>
    <div class="cf-bd" id="cfBody"></div>
    <div class="cf-ft"><button type="button" class="cf-cancel" onclick="rcClose()">Cancel</button>
        <div class="cf-fr"><button type="button" class="cf-print" onclick="rcConfirm(true)"><span class="mi sm">print</span> Save &amp; Print</button><button type="button" class="cf-go" onclick="rcConfirm(false)"><span class="mi sm">check</span> <span id="cfGoTxt"></span></button></div></div>
</div></div>
<div class="mo" id="mAllocate"><div class="md cf-md" role="dialog" aria-label="Allocate seat">
    <div class="cf-hd"><span class="cf-ico" style="background:#dbeafe;color:#2563eb"><span class="mi">event_seat</span></span>
        <div style="min-width:0;flex:1"><div class="cf-chips" id="azChips"></div><div class="cf-t" id="azTitle">Allocate Seat</div><div class="cf-s" id="azSub">Assign this vacant slot to a student or waitlist member</div></div>
        <button class="cf-x" onclick="azClose()" aria-label="Close"><span class="mi sm">close</span></button></div>
    <div class="cf-bd" id="azBody"></div>
    <div class="cf-ft"><button type="button" class="cf-cancel" onclick="azClose()">Cancel</button>
        <div class="cf-fr"><button type="button" class="cf-print" onclick="azConfirm(true)"><span class="mi sm">print</span> Save &amp; Print</button><button type="button" class="cf-go" onclick="azConfirm(false)"><span class="mi sm">check</span> <span id="azGo"></span></button></div></div>
</div></div>
<div class="mo" id="mRestore"><div class="md cf-md" role="dialog" aria-label="Re-assign seat">
    <div class="cf-hd"><span class="cf-ico" style="background:#dbeafe;color:#2563eb"><span class="mi">sync</span></span>
        <div style="min-width:0;flex:1"><div class="cf-chips" id="rsChips"></div><div class="cf-t" id="rsTitle">Re-assign Seat</div><div class="cf-s" id="rsSub"></div></div>
        <button class="cf-x" onclick="rcClose()" aria-label="Close"><span class="mi sm">close</span></button></div>
    <div class="cf-bd" id="rsBody"></div>
    <div class="cf-ft"><button type="button" class="cf-cancel" onclick="rcClose()">Cancel</button>
        <div class="cf-fr"><button type="button" class="cf-print" onclick="rcConfirm(true)"><span class="mi sm">print</span> Save &amp; Print</button><button type="button" class="cf-go" onclick="rcConfirm(false)"><span class="mi sm">check</span> <span id="rsGo"></span></button></div></div>
</div></div>
<div class="mo" id="mManage"><div class="md" style="max-width:560px">
    <div class="mh">
        <div style="min-width:0">
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><div id="mgSeatChip" style="display:inline-flex;align-items:center;height:22px;padding:0 10px;border-radius:999px;background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase">Seat</div><span class="rw-pill r" id="mgExt">Extension used</span></div>
            <div class="mt" style="margin-top:6px">Manage Extended Hold</div>
            <div class="rw-kpi-note" style="margin-top:2px;white-space:normal">Update hold date, toggle temporary gate access, or cancel this extension</div>
        </div>
        <button class="mc" onclick="closeM('mManage')"><span class="mi sm">close</span></button>
    </div>
    <div class="mb" id="mgBody"></div>
    <div class="mf" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
        <div>
            <button class="btn" style="color:#b91c1c;border:1px solid #fecaca;background:#fff5f5" onclick="renManageCancel()">Cancel Extension</button>
            <div class="rw-kpi-note" style="margin-top:4px;white-space:normal">Returns seat to Overdue status</div>
        </div>
        <div style="display:flex;gap:8px"><button class="btn bg" onclick="closeM('mManage')">Close</button><button class="btn bp" onclick="renManageSave()"><span class="mi sm">check</span> Save Changes</button></div>
    </div>
</div></div>
<div class="mo" id="mRenew"><div class="md">
        <div class="mh"><div class="mt">🔄 Renew Student</div><button class="mc" onclick="closeM('mRenew')"><span class="mi sm">close</span></button></div>
        <div class="mb">
            <div id="mRenewStudentInfo" style="background:var(--sf2);border-radius:var(--r2);padding:12px;margin-bottom:14px"></div>
            <div class="fg">
                <div class="fgi"><label>Extend By</label>
                    <select id="ren-extend">
                        <option value="1">1 Month</option>
                        <option value="2">2 Months</option>
                        <option value="3">3 Months</option>
                        <option value="6">6 Months</option>
                    </select>
                </div>
                <div class="fgi"><label>New Due Date</label><input id="ren-newdate" type="date" style="background:var(--sf2)" title="You can override the calculated date"></div>
                <div class="fgi"><label>Fee Amount (₹)</label><input id="ren-fee" type="number" placeholder="0"></div>
                <div class="fgi"><label>Payment Mode</label>
                    <select id="ren-mode"><option>Cash</option><option>UPI</option><option>Bank Transfer</option><option>Cheque</option></select>
                </div>
                <div class="fgi full"><label>Notes</label><input id="ren-notes" placeholder="Optional renewal note"></div>
            </div>
            <div id="ren-summary" style="margin-top:12px;padding:10px 12px;border-radius:var(--r2);font-size:12px;color:var(--tx2);border:1px solid transparent"></div>
            <div id="ren-balance-warn" style="display:none;margin-top:6px;padding:9px 12px;background:rgba(234,88,12,.08);border:1px solid rgba(234,88,12,.3);border-radius:var(--r2);font-size:12px;color:#c2410c"></div>
        </div>
        <div class="mf">
            <button class="btn bg" onclick="closeM('mRenew')">Cancel</button>
            <button class="btn bwa" style="font-size:11px" onclick="sendRenewalWA()">💬 Send WA</button>
            <button class="btn bp" onclick="confirmRenew()">✅ Confirm Renewal</button>
        </div>
    </div></div>

<!-- STAFF SALARY SLIP MODAL -->
<div class="mo" id="mSalarySlip"><div class="md">
        <div class="mh"><div class="mt">💰 Salary Slip</div><button class="mc" onclick="closeM('mSalarySlip')"><span class="mi sm">close</span></button></div>
        <div class="mb" id="mSalarySlipContent"></div>
        <div class="mf">
            <button class="btn bg" onclick="closeM('mSalarySlip')">Close</button>
            <button class="btn bp" onclick="printSalarySlip()">🖨 Print</button>
        </div>
    </div></div>

<!-- PWA INSTALL BANNER -->
<div class="pwa-banner" id="pwaBanner" onclick="installPWA()">
    <span class="mi" style="font-size:22px">install_mobile</span>
    <div style="flex:1"><div style="font-size:13px;font-weight:700">Install Library App</div><div style="font-size:11px;opacity:.85">Add to home screen for quick access</div></div>
    <button onclick="event.stopPropagation();document.getElementById('pwaBanner').classList.remove('show')" style="background:rgba(255,255,255,.2);border:none;color:#fff;border-radius:6px;padding:4px 8px;cursor:pointer;font-size:11px">Later</button>
</div>

<div class="toast-wrap" id="toastWrap"></div>
<div class="act-menu" id="actMenuPortal"></div>
<div class="sb-tooltip" id="sbTooltip"></div>
<div class="act-menu" id="avatarMenu" style="min-width:244px;padding-top:6px">
    <div class="avh">
        <div class="avh-r1"><span class="avh-logo" id="avhLogo" data-ini="<?= $staffInitials ?>"><?= $staffInitials ?></span><div class="avh-nm"><?= $staffName ?></div></div>
        <div class="avh-r2"><span class="avh-id" title="Your Staff ID"><span class="mi sm">badge</span><span class="avh-dot"></span><?= htmlspecialchars($_SESSION['staff_id'] ?? 'N/A') ?></span></div>
    </div>
    <div class="act-sep"></div>
    <button class="act-item" onclick="closeAvatarMenu();navTo('myprofile')"><span class="mi sm">person</span>My Profile</button>
    <button class="act-item" onclick="closeAvatarMenu();openM('mChangePw')"><span class="mi sm">tune</span>Account Settings</button>
    <button class="act-item" onclick="closeAvatarMenu();navTo('help')"><span class="mi sm">help</span>Help & Support</button>
    <div class="act-sep"></div>
    <button class="act-item danger" onclick="closeAvatarMenu();logoutToast()"><span class="mi sm">logout</span>Logout</button>
</div>
<script>
    function avhSync(){
        const el = document.getElementById('avhLogo'); if (!el) return;
        const u = DB.settings?.logoUrl;
        el.innerHTML = u ? `<img src="${u}" alt="Library logo">` : renEsc(el.dataset.ini || '');
    }
    function toggleAvatarMenu(ev){
        avhSync();
        ev.stopPropagation();
        const menu = document.getElementById('avatarMenu');
        const btn = ev.currentTarget;
        const wasOpenForThis = menu.classList.contains('open') && menu.dataset.forBtn===btn.id;
        closeAvatarMenu();
        if(wasOpenForThis) return;
        const r = btn.getBoundingClientRect();
        menu.style.display='flex';
        const mh = menu.offsetHeight, mw = menu.offsetWidth;
        let top, left;
        if(r.left < 200){ // sidebar-side trigger: open upward to the right of the rail
            left = r.right + 10;
            top = Math.min(r.top, window.innerHeight - mh - 10);
        } else { // topbar trigger: open below, right-aligned
            top = r.bottom + 8;
            left = Math.min(r.right - mw, window.innerWidth - mw - 8);
        }
        menu.style.top = Math.max(8, top) + 'px';
        menu.style.left = Math.max(8, left) + 'px';
        menu.classList.add('open');
        menu.dataset.forBtn = btn.id || '';
        btn.classList.add('active');
        window._avBtn = btn;
    }
    function closeAvatarMenu(){
        const menu = document.getElementById('avatarMenu');
        menu.classList.remove('open');
        menu.style.display='none';
        delete menu.dataset.forBtn;
        if(window._avBtn){ window._avBtn.classList.remove('active'); window._avBtn=null; }
    }
    document.addEventListener('click', closeAvatarMenu);

    // ═══ SIDEBAR COLLAPSE + HOVER TOOLTIP ═══
    (function(){
        const sb = document.querySelector('.sb');
        if(!sb) return;
        if(localStorage.getItem('sbCollapsed')==='1') sb.classList.add('collapsed');
        const btn = document.getElementById('sbCollapseBtn');
        if(btn) btn.title = sb.classList.contains('collapsed') ? 'Expand sidebar' : 'Collapse sidebar';

        const tip = document.getElementById('sbTooltip');
        window._showSbTooltip = function(item){
            if(!item || !sb.classList.contains('collapsed')) return;
            const r = item.getBoundingClientRect();
            tip.textContent = item.getAttribute('data-label');
            tip.style.left = (r.right+10)+'px';
            tip.style.top = (r.top + r.height/2)+'px';
            tip.style.transform = 'translateY(-50%)';
            tip.classList.add('show');
        };
        sb.addEventListener('mouseenter', e=>{
            const item = e.target.closest && e.target.closest('.ni[data-label], .grp-hd[data-label]');
            window._showSbTooltip(item);
        }, true);
        sb.addEventListener('mouseleave', e=>{
            const item = e.target.closest && e.target.closest('.ni[data-label], .grp-hd[data-label]');
            if(!item) return;
            tip.classList.remove('show');
        }, true);
    })();
    function toggleSidebarCollapse(){
        const sb = document.querySelector('.sb');
        sb.classList.toggle('collapsed');
        const collapsed = sb.classList.contains('collapsed');
        localStorage.setItem('sbCollapsed', collapsed?'1':'0');
        const btn = document.getElementById('sbCollapseBtn');
        if(btn) btn.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
        document.getElementById('sbTooltip').classList.remove('show');
    }

    // ═══ API CONFIG ═══
    function sbBrToggle(){
        var btn = document.querySelector('#sbBr .sb-br-card');
        var menu = document.getElementById('sbBrMenu');
        if (!btn || !menu) return;
        var open = menu.hasAttribute('hidden');
        if (open) menu.removeAttribute('hidden'); else menu.setAttribute('hidden', '');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    document.addEventListener('click', function (e) {
        var box = document.getElementById('sbBr');
        if (!box || box.contains(e.target)) return;
        var menu = document.getElementById('sbBrMenu');
        if (menu) menu.setAttribute('hidden', '');
        var btn = box.querySelector('.sb-br-card');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    });
    const API = 'api/index.php';
    const IS_MAIN_BRANCH = <?= ((int)$curBranch['is_primary'] === 1) ? 'true' : 'false' ?>;
    const BRANCH_NAME    = <?= json_encode((string)$curBranch['name'], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    // Browser fallback storage is per branch so one branch never shows another's data
    const STAFF_ATT_KEY = 'staffAtt_<?= (int)$curBranch['id'] ?>';
    const REL_KEY = 'libra_releases_<?= (int)$curBranch['id'] ?>';

    // Global loading bar: runs while any API request is in flight
    let _gInflight = 0, _gTimer = null;
    function gBarStart(){ const b = document.getElementById('gBar'); if (!b) return; _gInflight++; clearTimeout(_gTimer); b.classList.remove('done'); b.classList.add('on'); }
    function gBarEnd(){
        _gInflight = Math.max(0, _gInflight - 1);
        if (_gInflight > 0) return;
        const b = document.getElementById('gBar'); if (!b) return;
        b.classList.add('done'); clearTimeout(_gTimer);
        _gTimer = setTimeout(() => b.classList.remove('on', 'done'), 380);
    }

    // Reads retry when the server (or a firewall in front of it) returns a non-JSON page.
    // Writes are never retried, so a request is never applied twice.
    async function apiGet(action, params = {}) {
        gBarStart();
        try {
            const qs = new URLSearchParams({ action, ...params }).toString();
            let last = '';
            for (let i = 0; i < 3; i++) {
                const r = await fetch(`${API}?${qs}`, { cache: 'no-store' });
                const txt = await r.text();
                try { return JSON.parse(txt); } catch (e) { last = txt; }
                await new Promise(res => setTimeout(res, 900 * (i + 1)));
            }
            throw new SyntaxError('Non-JSON response after retries: ' + String(last).slice(0, 40));
        } finally { gBarEnd(); }
    }

    async function apiPost(action, data = {}) {
        gBarStart();
        try {
            const r = await fetch(`${API}?action=${action}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            });
            return await r.json();
        } finally { gBarEnd(); }
    }

    // Shared pagination: 10 rows per page
    const PG_SIZE = 10;
    const pgState = {};
    function pgSlice(key, list){
        const st = pgState[key] || (pgState[key] = { p: 1 });
        const total = Math.max(1, Math.ceil(list.length / PG_SIZE));
        if (st.p > total) st.p = total;
        if (st.p < 1) st.p = 1;
        const start = (st.p - 1) * PG_SIZE;
        return { items: list.slice(start, start + PG_SIZE), p: st.p, total, count: list.length, start, key };
    }
    function pgGo(key, p){ const st = pgState[key]; if (!st) return; st.p = p; const a = document.querySelector('.page.active'); if (a) renderPage(a.id.replace('page-', '')); }
    function pgBar(key, pg){
        if (!pg || pg.count <= PG_SIZE) return '';
        const from = pg.start + 1, to = Math.min(pg.start + PG_SIZE, pg.count);
        let b = `<button type="button" onclick="pgGo('${key}',${pg.p - 1})" ${pg.p === 1 ? 'disabled' : ''} aria-label="Previous page">‹</button>`;
        for (let i = 1; i <= pg.total; i++) b += `<button type="button" class="${i === pg.p ? 'on' : ''}" onclick="pgGo('${key}',${i})">${i}</button>`;
        b += `<button type="button" onclick="pgGo('${key}',${pg.p + 1})" ${pg.p === pg.total ? 'disabled' : ''} aria-label="Next page">›</button>`;
        return `<div class="pg-bar"><span class="pg-info">${from}–${to} of ${pg.count}</span><div class="pg-btns">${b}</div></div>`;
    }

    // ═══ DB STATE ═══
    let DB = {
        students: [], batches: [], books: [], transactions: [],
        expenses: [], invoices: [], activities: [], notifications: [],
        settings: {name:'OPTMS Tech Study Library',phone:'+91 72820 71620',email:'admin@optms.co.in',
            addr:'Madhepura, Bihar - 852113',fine_per_day:5,loan_days:14,wa_number:'917282071620'},
        attendance: {}, waSendLog: [], staff: [],
        auditLog: []   // ✅ ADD THIS
    };
    let editBatchIdx = -1, editStaffIdx = -1;

    // ═══ INIT — loads all data from MySQL ═══
    async function initData() {
        try {
            const data = await apiGet('get_dashboard');

            // Map DB columns to JS camelCase used throughout the app
            DB.batches = (data.batches || []).map(b => ({
                id: b.id, name: b.name,
                startTime: b.start_time ? b.start_time.slice(0,5) : '08:00',
                endTime:   b.end_time   ? b.end_time.slice(0,5)   : '12:00',
                total: +b.total_seats, occupied: +b.occupied_seats,
                baseFee: +b.base_fee, acExtra: +b.ac_extra
            }));

            DB.students = (data.students || []).map(s => ({
                id: s.id, fname: s.fname, lname: s.lname, phone: s.phone,
                email: s.email || '', addr: s.addr || '',
                batchId: s.batch_id, seatType: s.seat_type, seat: s.seat,
                baseFee: +s.base_fee,
                discount: { type: s.discount_type, value: +s.discount_value, reason: s.discount_reason },
                netFee: +s.net_fee, paidAmt: +s.paid_amt,
                feeStatus: s.fee_status, paidOn: s.paid_on,
                dueDate: s.due_date, course: s.course,
                color: s.color || '#3d6ff0', joinDate: s.join_date,
                leaveDate: s.leave_date || null,
                leaveReason: s.leave_reason || '',
                deviceNo: s.device_no || '',
            }));

            DB.books = (data.books || []).map(b => ({
                id: b.id, title: b.title, author: b.author, isbn: b.isbn,
                category: b.category, copies: +b.copies, available: +b.available,
                shelf: b.shelf, emoji: b.emoji || '📘'
            }));

            DB.transactions = (data.transactions || []).map(t => ({
                id: t.id, studentId: t.student_id, bookId: t.book_id,
                issueDate: t.issue_date, dueDate: t.due_date,
                returnDate: t.return_date, fine: +t.fine, status: t.status
            }));

            DB.expenses = (data.expenses || []).map(e => ({
                id: e.id, name: e.name, amount: +e.amount,
                category: e.category, date: e.expense_date,
                notes: e.notes, emoji: e.emoji || '<span class="mi lg" style="color:#9a3412">account_balance_wallet</span>'
            }));

            DB.invoices = (data.invoices || []).map(i => ({
                id: i.id, studentId: i.student_id, type: i.type,
                amount: +i.amount, baseFee: +i.base_fee, discount: +i.discount,
                netFee: +i.net_fee, paidAmt: +i.paid_amt, balance: +i.balance,
                date: i.invoice_date,
                paidDate: i.paid_date || i.invoice_date || null,
                month: i.month, mode: i.mode, status: i.status,
                remarks: i.remarks || '',
                paymentDiscount: +i.payment_discount || 0,
            }));

            DB.activities = (data.activities || []).map(a => ({
                icon: a.icon, bg: a.bg, text: a.text,
                time: timeSince(a.created_at)
            }));

            DB.notifications = (data.notifications || []).map(n => ({
                id: +n.id, type: n.type, title: n.title, msg: n.msg,
                time: timeSince(n.created_at), read: !!+n.is_read
            }));

            if (data.staff) {
                // Super Admin is hidden from every staff/user list (only the owner's Admin account is shown)
                DB.staff = data.staff.filter(sf => sf.role !== 'super_admin').map(sf => ({
                    id: sf.id, name: sf.name, role: sf.role,
                    email: sf.email, phone: sf.phone, username: sf.username,
                    perms: {
                        students: !!+sf.perm_students, fees: !!+sf.perm_fees,
                        books: !!+sf.perm_books, expenses: !!+sf.perm_expenses,
                        reports: !!+sf.perm_reports, staff: !!+sf.perm_staff,
                        settings: !!+sf.perm_settings,
                        whatsapp: sf.perm_whatsapp !== undefined ? !!+sf.perm_whatsapp : true,
                        notifications: sf.perm_notifications !== undefined ? !!+sf.perm_notifications : true,
                    },
                    discountMax: +sf.perm_discount_max || 0,
                    actPerms: sf.act_perms ? (typeof sf.act_perms === 'string' ? JSON.parse(sf.act_perms) : sf.act_perms) : {},
                    status: sf.status
                }));
            }

            const s = data.settings || {};
            // A branch shows its own name everywhere (sidebar, receipts, messages).
            // The main branch keeps the library name from settings.
            DB.settings = {
                name:  (!IS_MAIN_BRANCH && BRANCH_NAME) ? BRANCH_NAME : (s.name || ''),
                phone: s.phone || '',
                email: s.email || '',
                addr:  s.addr  || '',
                fine:  +(s.fine_per_day || 5),
                days:  +(s.loan_days    || 14),
                acFee: +(s.ac_fee || s.ac_extra || 200),
                waNumber: s.wa_number || '',
                logoUrl: s.logo_url || '',
                upiId:  s.upi_id   || '7282071620@okaxis'
            };
            // Apply logo and library name to sidebar immediately on load
            if (DB.settings.logoUrl) applyLogo(DB.settings.logoUrl);
            const nameEl = document.getElementById('sidebar-lib-name');
            if (nameEl && DB.settings.name) nameEl.textContent = DB.settings.name;

            // Apply nav permissions for the logged-in staff member
            if (data.me) {
                window._me = data.me; // store globally so collectFee can read it
                applyNavPerms(data.me);
            }

            // ── Fire all secondary calls IN PARALLEL (saves ~800ms vs sequential awaits) ──
            const today = new Date().toISOString().split('T')[0];
            const [attData, waLogRes, auditData, salData] = await Promise.all([
                apiGet('get_attendance', { date: today }).catch(e => { console.warn('get_attendance failed:', e); return {}; }),
                apiGet('get_wa_log').catch(e => { console.warn('get_wa_log failed:', e); return []; }),
                apiGet('get_audit_log').catch(e => { console.warn('get_audit_log failed:', e); return {}; }),
                apiGet('get_salary').catch(e => { console.warn('get_salary failed:', e); return {}; }),
            ]);

            // Attendance — default to absent until manually marked or saved
            DB.attendance = attData.attendance || {};
            DB.students.forEach(st => { if (!DB.attendance[st.id]) DB.attendance[st.id] = 'absent'; });

            // WA log
            const waRows = Array.isArray(waLogRes) ? waLogRes : (waLogRes.logs || []);
            DB.waSendLog = waRows.map(l => ({
                time: l.created_at ? l.created_at.slice(11,16) : '',
                to: l.sent_to, preview: l.preview, type: l.type
            }));

            // Audit log
            const auditRows = Array.isArray(auditData) ? auditData : (auditData.logs || auditData.records || []);
            DB.auditLog = auditRows.map(a => {
                const isoTs = a.created_at ? a.created_at.replace(' ', 'T') : null;
                return {
                    id: a.id, who: a.who || 'Admin', type: a.type || 'other', text: a.text || '',
                    time: timeSince(isoTs), ts: isoTs ? new Date(isoTs).getTime() : Date.now()
                };
            });

            // Staff salaries
            DB.staffSalary = salData.salaries || {};

            // Biometric preload — after parallel block so dashboard stat card shows correct count
            try { await loadAttBiometric(); } catch(e) { console.warn('biometric preload failed:', e); }

        } catch(e) {
            console.error('Init failed:', e);
            toast('Failed to load data from server: ' + (e && e.message ? e.message : 'unknown error'), 'er');
        }
        refreshAll();
    }

    function timeSince(ts) {
        if (!ts) return 'Just now';
        // MySQL returns "YYYY-MM-DD HH:MM:SS" — normalize to ISO for cross-browser parsing
        const normalized = typeof ts === 'string' ? ts.replace(' ', 'T') : ts;
        const diff = Math.floor((Date.now() - new Date(normalized)) / 1000);
        if (isNaN(diff) || diff < 60) return 'Just now';
        if (diff < 3600) return Math.floor(diff/60) + ' min ago';
        if (diff < 86400) return Math.floor(diff/3600) + ' hr ago';
        return Math.floor(diff/86400) + ' day(s) ago';
    }

    // ═══ PERMISSION-BASED NAV ENFORCEMENT ═══
    function applyNavPerms(me) {
        // Admins always see everything
        if (me.role === 'admin') return;

        // ── Page-level gates (hide full sidebar items) ──
        const PAGE_PERM = {
            students:        'perm_students',
            enroll:          'perm_students',
            seats:           'perm_students',
            attendance:      'perm_students',
            fees:            'perm_fees',
            invoices:        'perm_fees',
            books:           'perm_books',
            transactions:    'perm_books',
            expenses:        'perm_expenses',
            reports:         'perm_reports',
            analytics:       'perm_reports',
            staff:           'perm_staff',
            staff_attendance:'perm_staff',
            renewal:         'perm_staff',
            audit:           'perm_staff',
            settings:        'perm_settings',
            whatsapp:        'perm_whatsapp',
            notifications:   'perm_notifications',
        };

        document.querySelectorAll('.ni[data-page]').forEach(el => {
            const page = el.dataset.page;
            const permKey = PAGE_PERM[page];
            if (permKey && !+me[permKey]) {
                el.style.display = 'none';
            }
        });

        // Also hide empty section group headers (ns) that have no visible items
        document.querySelectorAll('.ns').forEach(ns => {
            const items = ns.querySelectorAll('.ni');
            const allHidden = Array.from(items).every(i => i.style.display === 'none');
            if (allHidden) ns.style.display = 'none';
        });

        // ── Action-level gates (hide specific buttons inside pages) ──
        // me.actPerms comes from the server as a JSON object
        const ap = me.actPerms || {};
        document.querySelectorAll('[data-action]').forEach(el => {
            const action = el.dataset.action;
            // If explicitly set to false, hide the button
            if (action && ap[action] === false) {
                el.style.display = 'none';
            }
        });

        // Also gate inline dynamically-rendered buttons via a global flag
        // so renderStudents / renderFees etc can check it too
        window._actPerms = ap;
    }

    // Helper any render function can call: canDo('collect_fee')
    function canDo(action) {
        if (!window._actPerms) return true; // admin / not set = allow all
        const v = window._actPerms[action];
        return v === undefined ? true : !!v; // undefined = not restricted
    }

    // ═══ NAVIGATION ═══
    const SHORT_TITLES={holdrules:'Hold Rules',subscription:'Subscription',students:'Students',archived:'Archived',seats:'Seats',attendance:'Attendance',books:'Books',transactions:'Issue & Return',fees:'Fees',whatsapp:'WhatsApp',staff:'Staff',staff_attendance:'Staff Attendance',renewal:'Renewals',notifications:'Alerts',myprofile:'Profile',help:'Help',audit:'Audit Log'};
    const PAGE_TITLES={holdrules:'Hold & Reminder Rules',subscription:'Subscription',dashboard:'Dashboard',students:'All Students',archived:'Archived Students',seats:'Seat Allocation',attendance:'Attendance',books:'Books Catalog',transactions:'Issue & Returns',fees:'Fee Management',invoices:'Invoices',expenses:'Expenses',reports:'Reports',analytics:'Analytics',whatsapp:'WhatsApp Messaging',staff:'Staff & Users',staff_attendance:'Staff Attendance & Salary',renewal:'Student Renewals',audit:'Audit Log',notifications:'Notifications',settings:'Settings',myprofile:'My Profile',help:'Help & Support'};
    function navTo(page){
        document.querySelectorAll('.ni').forEach(n=>n.classList.remove('active'));
        document.querySelectorAll('.grp').forEach(g=>g.classList.remove('has-active'));
        const ni=document.querySelector(`.ni[data-page="${page}"]`);
        if(ni){
            ni.classList.add('active');
            const grp = ni.closest('.grp');
            if(grp){ grp.classList.add('open'); grp.classList.add('has-active'); }
        }
        document.querySelectorAll('.page').forEach(p=>p.classList.remove('active'));
        const pg=document.getElementById('page-'+page);if(pg)pg.classList.add('active');
        document.getElementById('topTitle').textContent=(window.innerWidth<=640&&SHORT_TITLES[page])||PAGE_TITLES[page]||page;
        gBarStart(); setTimeout(gBarEnd, 320);
        renderPage(page);
    }
    function toggleGroup(id, firstPage, ev){
        const sb = document.querySelector('.sb');
        if(sb && sb.classList.contains('collapsed')){
            if(ev) ev.stopPropagation();
            showGroupFlyout(id, firstPage, ev.currentTarget);
            return;
        }
        const grp = document.getElementById(id);
        if (!grp) return;
        if (grp.classList.contains('open')) { setGroupOpen(grp, false); return; }
        document.querySelectorAll('.sb .grp.open').forEach(g => { if (g !== grp) setGroupOpen(g, false); });
        setGroupOpen(grp, true);
    }
    // Animates a submenu to its real height (no fixed 600px cap), then closes it smoothly.
    function setGroupOpen(grp, open){
        const sub = grp.querySelector(':scope > .sub');
        if (!sub) { grp.classList.toggle('open', open); return; }
        clearTimeout(sub._settle);
        sub.classList.remove('settled');
        if (open) {
            grp.classList.add('open');
            sub.style.maxHeight = sub.scrollHeight + 'px';
            sub._settle = setTimeout(() => { if (grp.classList.contains('open')) { sub.classList.add('settled'); sub.style.maxHeight = ''; } }, 340);
        } else {
            sub.style.maxHeight = sub.scrollHeight + 'px';
            void sub.offsetHeight;
            sub.style.maxHeight = '0px';
            grp.classList.remove('open');
        }
    }
    function showGroupFlyout(groupId, firstPage, btnEl){
        const tip = document.getElementById('sbTooltip');
        if(tip) tip.classList.remove('show');
        const portal = document.getElementById('actMenuPortal');
        const wasOpenForThis = portal.classList.contains('open') && portal.dataset.forId===groupId;
        closeActMenu();
        if(wasOpenForThis){
            if(window._showSbTooltip) window._showSbTooltip(btnEl);
            return;
        }
        const subEl = document.querySelector('#'+groupId+' .sub');
        const subItems = subEl ? Array.from(subEl.querySelectorAll('.ni')) : [];
        if(!subItems.length){ navTo(firstPage); return; }
        portal.innerHTML = subItems.map(ni=>{
            const page = ni.getAttribute('data-page');
            const label = ni.getAttribute('data-label') || ni.textContent.trim();
            const iconEl = ni.querySelector('.ni-ic');
            const icon = iconEl ? iconEl.textContent.trim() : 'chevron_right';
            return `<button class="act-item" onclick="closeActMenu();navTo('${page}')"><span class="mi sm">${icon}</span>${label}</button>`;
        }).join('');
        portal.dataset.forId = groupId;
        portal.style.display='flex';
        const r = btnEl.getBoundingClientRect();
        const mh = portal.offsetHeight, mw = portal.offsetWidth;
        let top = Math.min(r.top, window.innerHeight - mh - 8);
        let left = r.right + 10;
        portal.style.top = Math.max(8, top) + 'px';
        portal.style.left = left + 'px';
        portal.classList.add('open');
        btnEl.classList.add('active');
        window._actMenuBtn = btnEl;
    }
    document.querySelectorAll('.ni[data-page]').forEach(el=>{
        el.addEventListener('click',()=>{if(el.dataset.page==='enroll'){openM('mEnroll');return;}navTo(el.dataset.page);});
    });
    function renderPage(p){
        const map={holdrules:()=>hrRender(),subscription:renderSubscription,dashboard:renderDash,students:renderStudents,archived:loadArchived,seats:renderSeats,attendance:renderAtt,books:renderBooks,transactions:renderTx,fees:renderFees,invoices:renderInv,expenses:renderExp,analytics:renderAnal,whatsapp:renderWA,staff:renderStaff,staff_attendance:renderStaffAtt,renewal:renderRenewal,audit:renderAudit,notifications:renderNotifs,settings:renderSettings,biometric:renderBiometric,myprofile:renderMyProfile,help:renderHelp};
        if(map[p])map[p]();
    }

    // ═══ MY PROFILE ═══
    function renderMyProfile(){
        const myId = <?= json_encode($_SESSION['staff_id'] ?? null) ?>;
        const me = (DB.staff||[]).find(s=>String(s.id)===String(myId)) || {};
        const rows = [
            ['Staff ID', myId || '—'],
            ['Username', me.username || '—'],
            ['Role', me.role ? (me.role.charAt(0).toUpperCase()+me.role.slice(1)) : <?= json_encode($staffRole) ?>],
            ['Email', me.email || '—'],
            ['Phone', me.phone || '—'],
        ];
        document.getElementById('myProfileInfo').innerHTML = rows.map(([label,val])=>`
            <div style="display:flex;justify-content:space-between;align-items:center;padding:9px 0;border-bottom:1px solid var(--br)">
                <span style="font-size:11.5px;color:var(--tx3);font-weight:600">${label}</span>
                <span style="font-size:12.5px;font-weight:600;color:var(--tx)">${val}</span>
            </div>`).join('') + `<div style="font-size:10.5px;color:var(--tx3);margin-top:10px">Contact your admin to update these account details.</div>`;
    }

    // ═══ HELP & SUPPORT ═══
    const HELP_FAQS = [
        ['How do I enroll a new student?', 'Go to All Students → Enroll, or use the Enroll button in the topbar / Quick Actions on the Dashboard. Fill in personal info, pick a batch and seat type, apply any discount, then confirm — a WhatsApp welcome message can be sent automatically.'],
        ['How do I collect a fee payment?', 'Open the student from All Students and use Collect Fee, or use the quick Collect button in the row\'s action menu. You can record full or partial payments, and the balance carries forward automatically.'],
        ['How do I apply a discount to a student\'s fee?', 'While enrolling or editing a student, choose a Discount Type (Flat Amount or Percentage), enter the value and an optional reason — the Net Fee updates automatically.'],
        ['How do I check seat availability?', 'Go to Seat Allocation to see live occupancy for every batch, or check the Batch Seat Availability cards on the Dashboard.'],
        ['How do I issue or return a book?', 'Go to Books Catalog → Issue/Returns. Search the student and book, then issue; returning works the same way and calculates any late fine automatically.'],
        ['How do I send a WhatsApp reminder for due fees?', 'Use the WhatsApp icon next to any student row for a single reminder, or go to the WhatsApp page for bulk reminders to every student who is pending, partial or overdue.'],
        ['How do I renew a student\'s membership?', 'Go to Student Renewals to see everyone due soon or overdue, and renew them individually or in bulk with a new duration and fee.'],
        ['What does the Biometric Fee Gate do?', 'When enabled in Settings, it blocks door access via your biometric device for any student whose fee is currently overdue, until they pay.'],
        ['How do I export invoices or reports?', 'Open a student\'s profile or the Invoices page for individual invoice PDFs, or go to Reports for exportable summaries.'],
    ];
    function renderHelp(){
        const list = document.getElementById('helpFaqList');
        if(!list) return;
        list.innerHTML = HELP_FAQS.map((f,i)=>`
            <div class="faq-item" data-q="${f[0].toLowerCase()}" data-a="${f[1].toLowerCase()}">
                <button class="faq-q" onclick="this.closest('.faq-item').classList.toggle('open')">${f[0]}<span class="mi sm">expand_more</span></button>
                <div class="faq-a"><p>${f[1]}</p></div>
            </div>`).join('');
        document.getElementById('helpSearchInp').value='';
        document.getElementById('helpFaqEmpty').style.display='none';
    }
    function filterHelpFaqs(q){
        q=q.trim().toLowerCase();
        let visible=0;
        document.querySelectorAll('#helpFaqList .faq-item').forEach(el=>{
            const match = !q || el.dataset.q.includes(q) || el.dataset.a.includes(q);
            el.style.display = match ? '' : 'none';
            if(match) visible++;
        });
        document.getElementById('helpFaqEmpty').style.display = visible===0 ? 'block' : 'none';
    }
    function contactSupportWA(){
        const num = (document.getElementById('s-wa')?.value || '919709900158').replace(/\D/g,'');
        window.open(`https://wa.me/${num}?text=${encodeURIComponent('Hi, I need help with the OPTMS ERP system.')}`, '_blank');
    }
    function contactSupportEmail(){
        const email = document.getElementById('s-email')?.value || 'support@optmstech.com';
        window.location.href = `mailto:${email}?subject=${encodeURIComponent('OPTMS ERP Support')}`;
    }

    // ═══ DASHBOARD ═══
    let calDate=new Date(new Date().getFullYear(),new Date().getMonth(),1); // always start at current month
    let _batchOccChart=null, _feeTrendChart=null;
    function renderDashCharts(){
        if(!window.Chart) return;
        const now = new Date();
        // ── Batch-wise occupancy: vertical stacked bars, total seats labelled above each bar ──
        const batchCanvas = document.getElementById('batchOccChart');
        if(batchCanvas){
            const bs = DB.batches;
            const totalLbl = {
                id:'dxTotals',
                afterDatasetsDraw(c){
                    const ctx=c.ctx, m0=c.getDatasetMeta(0), m1=c.getDatasetMeta(1);
                    ctx.save(); ctx.font='600 10px Inter, sans-serif'; ctx.fillStyle='#334155'; ctx.textAlign='center';
                    bs.forEach((b,i)=>{ const el=m1.data[i]||m0.data[i]; if(!el) return; ctx.fillText(b.total+' seats', el.x, el.y-7); });
                    ctx.restore();
                }
            };
            if(_batchOccChart) _batchOccChart.destroy();
            _batchOccChart = new Chart(batchCanvas,{
                type:'bar',
                plugins:[totalLbl],
                data:{ labels: bs.map(b=>{ const sh=x=>fmtT(x).replace(':00','').replace(' ',''); const t=(b.startTime&&b.endTime)?(sh(b.startTime)+'–'+sh(b.endTime)):''; return t?[b.name||('Batch '+b.id), t]:(b.name||('Batch '+b.id)); }), datasets:[
                    {label:'Occupied', data:bs.map(b=>b.occupied), backgroundColor:'#3d6ff0', borderRadius:{topLeft:0,topRight:0,bottomLeft:0,bottomRight:0}, stack:'s', barPercentage:.55, categoryPercentage:.7},
                    {label:'Vacant', data:bs.map(b=>b.total-b.occupied), backgroundColor:'#c9d8fb', borderRadius:{topLeft:6,topRight:6,bottomLeft:0,bottomRight:0}, stack:'s', barPercentage:.55, categoryPercentage:.7}
                ]},
                options:{
                    responsive:true, maintainAspectRatio:false,
                    layout:{padding:{top:22}},
                    plugins:{ legend:{display:false}, tooltip:{callbacks:{label:c=>c.dataset.label+': '+c.parsed.y}} },
                    scales:{
                        x:{ stacked:true, grid:{display:false}, border:{display:false}, ticks:{color:'#64748b', font:{size:9.5}, maxRotation:0, minRotation:0, autoSkip:false} },
                        y:{ stacked:true, beginAtZero:true, grid:{color:'rgba(15,23,42,0.06)'}, border:{display:false}, ticks:{color:'#64748b', font:{size:10}, precision:0} }
                    }
                }
            });
        }
        // ── Fee collection trend: smooth line with gradient fill, last 6 months ──
        const trendCanvas = document.getElementById('feeTrendChart');
        if(trendCanvas){
            const months = [];
            for(let i=5;i>=0;i--){
                const d = new Date(now.getFullYear(), now.getMonth()-i, 1);
                months.push({ y:d.getFullYear(), m:d.getMonth(), collected:0, label:d.toLocaleDateString('en-IN',{month:'short'}) });
            }
            DB.invoices.forEach(inv=>{
                if(!inv.paidOn && inv.status!=='paid') return;
                const d = new Date(inv.paidOn || inv.createdAt || now);
                const b = months.find(x=>x.y===d.getFullYear() && x.m===d.getMonth());
                if(b && (inv.status==='paid' || inv.status==='partial')) b.collected += inv.paidAmt||0;
            });
            // change vs previous half (last 3 months vs the 3 before)
            const prev3 = months.slice(0,3).reduce((a,b)=>a+b.collected,0);
            const last3 = months.slice(3).reduce((a,b)=>a+b.collected,0);
            const pillEl = document.getElementById('dxTrendPill');
            if(pillEl){
                if(prev3>0){
                    const pct=((last3-prev3)/prev3*100);
                    const up=pct>=0;
                    pillEl.className='dx-pill '+(up?'dx-good':'dx-bad');
                    pillEl.textContent=(up?'↑ +':'↓ ')+Math.abs(pct).toFixed(1)+'% vs previous half';
                } else { pillEl.className='dx-pill dx-vi'; pillEl.textContent='Collection trend'; }
            }
            const ctx = trendCanvas.getContext('2d');
            const grad = ctx.createLinearGradient(0,0,0,220);
            grad.addColorStop(0,'rgba(61,111,240,0.28)'); grad.addColorStop(1,'rgba(61,111,240,0)');
            if(_feeTrendChart) _feeTrendChart.destroy();
            _feeTrendChart = new Chart(trendCanvas,{
                type:'line',
                data:{ labels: months.map(m=>m.label), datasets:[{
                    label:'Collected', data: months.map(m=>m.collected),
                    borderColor:'#3d6ff0', backgroundColor:grad, fill:true, tension:.4,
                    pointBackgroundColor:'#fff', pointBorderColor:'#3d6ff0', pointBorderWidth:2, pointRadius:4, pointHoverRadius:6, borderWidth:2.5
                }]},
                options:{
                    responsive:true, maintainAspectRatio:false,
                    plugins:{ legend:{display:false}, tooltip:{callbacks:{label:c=>'Collected: ₹'+Math.round(c.parsed.y).toLocaleString('en-IN')}} },
                    scales:{
                        x:{ grid:{display:false}, border:{display:false}, ticks:{color:'#64748b', font:{size:10}} },
                        y:{ beginAtZero:true, grid:{color:'rgba(15,23,42,0.06)'}, border:{display:false}, ticks:{color:'#64748b', font:{size:10}, callback:v=>'₹'+(v>=1000?Math.round(v/1000)+'K':Math.round(v))} }
                    }
                }
            });
        }
    }

    function renderDash(){
        // ── Greeting header ──
        const greetEl = document.getElementById('greetHdrText');
        if(greetEl){
            const hr = new Date().getHours();
            const word = hr<12 ? 'Good morning' : hr<17 ? 'Good afternoon' : 'Good evening';
            greetEl.textContent = `${word}, ${greetEl.dataset.name}`;
        }
        const dateEl = document.getElementById('greetHdrDate');
        if(dateEl) dateEl.textContent = new Date().toLocaleDateString('en-IN',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
        const todayStr = new Date().toISOString().split('T')[0];
        const collectedToday = DB.invoices.filter(i=>(i.paidDate||'').slice(0,10)===todayStr).reduce((a,i)=>a+(i.paidAmt||0),0);
        const todayEl = document.getElementById('greetHdrToday');
        if(todayEl) todayEl.textContent = '₹'+collectedToday.toLocaleString('en-IN');

        const s=DB.students;
        const paid=s.filter(x=>x.feeStatus==='paid');
        const partial=s.filter(x=>x.feeStatus==='partial');
        const pending=s.filter(x=>x.feeStatus==='pending');
        const overdue=s.filter(x=>x.feeStatus==='overdue');
        const totalRev=DB.invoices.reduce((a,i)=>a+i.paidAmt,0);
        const liveInvs=DB.invoices.filter(i=>!!DB.students.find(x=>x.id===i.studentId));
        const deadInvs=DB.invoices.filter(i=>!DB.students.find(x=>x.id===i.studentId));
        const revLivePaid=liveInvs.filter(i=>i.status==='paid').reduce((a,i)=>a+i.paidAmt,0);
        const revLivePartial=liveInvs.filter(i=>i.status==='partial').reduce((a,i)=>a+i.paidAmt,0);
        const revFromDeleted=deadInvs.reduce((a,i)=>a+i.paidAmt,0);
        const activeStudentRev=revLivePaid+revLivePartial;
        const totalExp=DB.expenses.reduce((a,e)=>a+e.amount,0);
        const issTx=DB.transactions.filter(t=>t.status!=='returned');
        const odTx=DB.transactions.filter(t=>t.status==='overdue');
        const totalSeats=DB.batches.reduce((a,b)=>a+b.total,0);
        const occSeats=DB.batches.reduce((a,b)=>a+b.occupied,0);
        const prsnt=DB.students.filter(st=>DB.attendance[st.id]==='present').length;
        const totalDiscount=s.reduce((a,x)=>a+(x.baseFee-x.netFee),0);
        const allDue=[...pending,...overdue,...partial].reduce((a,x)=>a+(x.netFee-x.paidAmt),0);

        document.getElementById('dashAlerts').innerHTML= overdue.length ? `
    <div class="flex items-center gap-md p-md rounded-xl border border-[#fecdd3] bg-[#fff1f2] shadow-sm">
        <span class="mi" style="font-size:19px;color:#be123c">emergency</span>
        <div style="flex:1">
            <div class="font-label-md text-label-md font-bold text-on-surface mb-xxs">Fee Overdue Alert</div>
            <div class="font-label-sm text-label-sm text-on-surface-variant leading-relaxed">${overdue.length} students overdue — seats highlighted in red. Full breakdown below in Fee Overview.</div>
        </div>
        <button class="btn bd" style="flex-shrink:0" onclick="bulkSend('overdue')"><span class="mi sm">chat</span>Send Reminders</button>
    </div>` : '';

        // ── Top dashboard: 8 KPI cards + 3 panels (reference design) ──
        const _now = new Date();
        const _inMonth = (d, ref) => { const x = new Date(d); return !isNaN(x) && x.getMonth()===ref.getMonth() && x.getFullYear()===ref.getFullYear(); };
        const _prevM = new Date(_now.getFullYear(), _now.getMonth()-1, 1);
        const newThis = s.filter(x=>_inMonth(x.joinDate,_now)).length;
        const newPrev = s.filter(x=>_inMonth(x.joinDate,_prevM)).length;
        const avail = Math.max(totalSeats-occSeats,0);
        const occPctSeats = totalSeats ? Math.round(occSeats/totalSeats*100) : 0;
        const peakOcc = DB.batches.reduce((m,b)=>Math.max(m, b.total? Math.round(b.occupied/b.total*100):0), 0);
        const attRate = s.length ? Math.round(prsnt/s.length*100) : 0;
        const bioIn = (typeof _bioToday!=='undefined' ? Object.values(_bioToday) : []).filter(b=>b.in).length;
        const discStu = s.filter(x=>x.baseFee>x.netFee);
        const avgWaiver = discStu.length ? Math.round(discStu.reduce((a,x)=>a+(x.baseFee-x.netFee)/x.baseFee,0)/discStu.length*100) : 0;
        const returned = DB.transactions.filter(t=>t.status==='returned').length;
        const odPct = issTx.length ? Math.round(odTx.length/issTx.length*100) : 0;
        const fullyPct = s.length ? Math.round(paid.length/s.length*100) : 0;
        const dueCount = pending.length+partial.length+overdue.length;

        const card = (icon, grad, label, pill, value, sub, bar) => `
    <div class="dx-card">
        <div class="dx-ic" style="background:${grad}"><span class="mi">${icon}</span></div>
        <div class="dx-main">
            <div class="dx-top"><span class="dx-lb">${label}</span>${pill}</div>
            <div class="dx-val">${value}</div>
            ${bar ? `<div class="dx-bar"><span style="width:${bar.pct}%;background:${bar.color}"></span></div>` : ''}
            <div class="dx-sub">${sub}</div>
        </div>
    </div>`;
        const pill = (txt, tone) => `<span class="dx-pill dx-${tone}">${txt}</span>`;

        const cards = [
          card('school','linear-gradient(135deg,#4f8cff,#2456e6)', 'Total Students',
               pill(`+${newThis} this month`,'good'), s.length, `${newPrev} added last month`),
          card('chair','linear-gradient(135deg,#34d399,#15803d)', 'Seats Available',
               pill(`${avail} vacant seats`,'good'), `${avail}<small> / ${totalSeats}</small>`,
               `Peak occupancy: ${peakOcc}%`, {pct:occPctSeats, color:'#16a34a'}),
          card('money_off','linear-gradient(135deg,#f87171,#dc2626)', 'Total Due',
               pill(`${dueCount} students pending`,'bad'), fmt(allDue), `${overdue.length} overdue`),
          card('redeem','linear-gradient(135deg,#fbbf24,#ea580c)', 'Discounts Given',
               pill(`${discStu.length} students`,'warn'), fmt(totalDiscount), `Average waiver: ${avgWaiver}%`),
          card('menu_book','linear-gradient(135deg,#a78bfa,#6d28d9)', 'Books Issued',
               pill(`${odTx.length} overdue · ${odPct}%`,'bad'), issTx.length, `${returned} returned on time`),
          card('fact_check','linear-gradient(135deg,#38bdf8,#0369a1)', 'Attendance Today',
               pill(`${attRate}% attendance rate`,'good'), `${prsnt}<small> students</small>`,
               `${prsnt} of ${s.length} present`, {pct:attRate, color:'#0284c7'}),
          card('fingerprint','linear-gradient(135deg,#8b5cf6,#4c1d95)', 'Biometric Check-ins',
               pill('via device','vi'), `${bioIn}<small> check-ins</small>`, 'Today, from device punches'),
          card('account_balance_wallet','linear-gradient(135deg,#d97706,#92400e)', 'Revenue Collected',
               pill(`${fmt(collectedToday)} live today`,'good'), fmt(activeStudentRev), `${fullyPct}% fully paid`)
        ].join('');

        const occ = totalSeats ? occSeats/totalSeats*100 : 0;
        const availPctD = totalSeats ? Math.round(avail/totalSeats*100) : 0;
        const occPctD = totalSeats ? Math.round(occ) : 0;
        const C = 2*Math.PI*52;
        const occArc = (occSeats/(totalSeats||1))*C, availArc = (avail/(totalSeats||1))*C;

        document.getElementById('dashStats').innerHTML = cards + `
    <div class="dx-row" style="grid-column:1/-1">
        <div class="dx-panel">
            <div class="dx-ph"><span class="dx-pt">Quick Summary</span></div>
            <div class="dx-donut-wrap">
                <svg viewBox="0 0 140 140" class="dx-donut" aria-label="Seat availability">
                    <circle cx="70" cy="70" r="52" fill="none" stroke="#eef2fb" stroke-width="16"/>
                    <circle cx="70" cy="70" r="52" fill="none" stroke="#3d6ff0" stroke-width="16" stroke-linecap="round"
                        stroke-dasharray="${occArc.toFixed(1)} ${C.toFixed(1)}" transform="rotate(-90 70 70)"/>
                    <circle cx="70" cy="70" r="52" fill="none" stroke="#22c55e" stroke-width="16" stroke-linecap="round"
                        stroke-dasharray="${availArc.toFixed(1)} ${C.toFixed(1)}" stroke-dashoffset="${(-occArc).toFixed(1)}" transform="rotate(-90 70 70)"/>
                </svg>
                <div class="dx-donut-c"><div class="dx-donut-n">${totalSeats}</div><div class="dx-donut-s">Total Seats</div></div>
            </div>
            <div class="dx-legend">
                <div><span class="dx-dot" style="background:#22c55e"></span>Available<b>${avail}</b><em>${availPctD}%</em></div>
                <div><span class="dx-dot" style="background:#3d6ff0"></span>Occupied<b>${occSeats}</b><em>${occPctD}%</em></div>
            </div>
        </div>
        <div class="dx-panel">
            <div class="dx-ph"><span class="dx-pt">Batch-wise Occupancy</span></div>
            <div class="dx-chart"><canvas id="batchOccChart" role="img" aria-label="Stacked bar chart of seat occupancy per batch"></canvas></div>
        </div>
        <div class="dx-panel">
            <div class="dx-ph"><span class="dx-pt">Fee Collection Trend — 6 Months</span><span id="dxTrendPill"></span></div>
            <div class="dx-chart"><canvas id="feeTrendChart" role="img" aria-label="Line chart of fee collection over six months"></canvas></div>
        </div>
    </div>`;
        renderDashCharts();

        // ── BATCH SEAT AVAILABILITY WITH FEE STATUS ──
        // Build seat→student map
        const seatMap={};
        DB.students.forEach(st=>{ if(st.seat&&st.batchId)seatMap[st.batchId+'_'+st.seat]=st; });
        let batchHTML='';
        DB.batches.forEach(b=>{
            const pct=Math.round(b.occupied/b.total*100);
            const fc=pct>=100?'sf-r':pct>=70?'sf-y':'sf-g';
            const sc=pct>=100?'bst-f':pct>=70?'bst-n':'bst-o';
            const vacCount=b.total-b.occupied;
            const bStudents=DB.students.filter(x=>x.batchId===b.id);
            const bDue=bStudents.filter(x=>x.feeStatus==='pending'||x.feeStatus==='partial').length;
            const bOD=bStudents.filter(x=>x.feeStatus==='overdue').length;
            batchHTML+=`<div class="panel" style="margin-bottom:10px">
      <div class="ph" style="padding:10px 14px">
        <div><div style="font-weight:600;font-size:13px">${batchEmoji(b.name)} ${b.name}</div>
          <div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${fmtT(b.startTime)}–${fmtT(b.endTime)} · ₹${b.baseFee}+AC₹${b.acExtra}</div></div>
        <div style="display:flex;align-items:center;gap:8px">
          <div class="bst ${sc}">${pct>=100?'Full':pct>=70?'Filling':'Open'}</div>
          ${bDue>0?`<span style="font-size:9px;background:rgba(230,126,34,.15);color:var(--or);padding:2px 6px;border-radius:3px;font-weight:700;font-family:var(--fm);display:inline-flex;align-items:center;gap:2px"><span class="mi" style="font-size:11px">schedule</span>${bDue} pending</span>`:''}
          ${bOD>0?`<span style="font-size:9px;background:rgba(192,68,79,.15);color:var(--ro);padding:2px 6px;border-radius:3px;font-weight:700;font-family:var(--fm);animation:pulseDue 1s infinite;display:inline-flex;align-items:center;gap:2px"><span class="mi" style="font-size:11px">error</span>${bOD} overdue</span>`:''}
        </div>
      </div>
      <div style="padding:8px 14px 12px">
        <div class="sbar"><div class="sfill ${fc}" style="width:${pct}%"></div></div>
        <div style="display:flex;justify-content:space-between;font-size:10px;font-family:var(--fm);color:var(--tx3)"><span>Total: <b>${b.total}</b></span><span style="color:var(--ro)">Occupied: <b>${b.occupied}</b></span><span style="color:var(--em)">Vacant: <b>${vacCount}</b></span></div>
      </div>
    </div>`;
        });
        document.getElementById('dashBatchCards').innerHTML=batchHTML;
        // Full-width row now — fit more columns responsively
        document.getElementById('dashBatchCards').style.gridTemplateColumns = window.innerWidth<600?'1fr':window.innerWidth<1100?'repeat(2,1fr)':'repeat(3,1fr)';

        // ── EXPENSE TRACKER ──
        const catTotals={};DB.expenses.forEach(e=>{catTotals[e.category]=(catTotals[e.category]||0)+e.amount;});
        const catColors={Staff:'var(--ro)',Utilities:'var(--gd)',Maintenance:'var(--vi)',Books:'var(--sk)',Supplies:'var(--ac)',Other:'var(--tx3)'};
        const catIcons={Staff:'badge',Utilities:'bolt',Maintenance:'build',Books:'menu_book',Supplies:'inventory_2',Other:'receipt_long'};
        document.getElementById('dashExpTracker').innerHTML=`<div class="pb">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <div><div style="font-size:9.5px;color:var(--tx3);font-family:var(--fm);text-transform:uppercase">TOTAL THIS MONTH</div><div style="font-size:22px;font-weight:700;color:var(--ro);font-family:var(--fd)">${fmt(totalExp)}</div></div>
      <div style="text-align:right"><div style="font-size:9.5px;color:var(--tx3);font-family:var(--fm);text-transform:uppercase">NET PROFIT</div><div style="font-size:22px;font-weight:700;color:var(--em);font-family:var(--fd)">${fmt(totalRev-totalExp)}</div></div>
    </div>
    ${Object.entries(catTotals).map(([cat,amt])=>{const pct=Math.round(amt/totalExp*100);return`<div style="margin-bottom:8px"><div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px"><span style="color:var(--tx2)">${cat}</span><span style="font-family:var(--fm);font-weight:700">₹${amt.toLocaleString()} (${pct}%)</span></div><div class="prg"><div class="prf" style="width:${pct}%;background:${catColors[cat]||'var(--ac)'}"></div></div></div>`;}).join('')}
    <div style="margin-top:10px;display:flex;flex-direction:column;gap:6px">
      ${DB.expenses.slice(0,4).map(e=>`<div class="ei2"><div class="eic" style="background:rgba(74,124,111,.1)"><span class="mi sm" style="color:var(--ac)">${catIcons[e.category]||'receipt_long'}</span></div><div style="flex:1"><div class="en2">${e.name}</div><div class="ed">${fmtDate(e.date)}</div></div><div class="ea ea-d">-₹${e.amount.toLocaleString()}</div></div>`).join('')}
    </div>
  </div>`;

        // ── FEE OVERVIEW ──
        document.getElementById('dashFeeOv').innerHTML=`<div class="panel" style="margin-bottom:8px"><div class="pb" style="padding-bottom:10px">
    <div class="fi"><div class="fd2" style="background:var(--em)"></div><div><div class="fn2">Fully Paid</div><div class="fsb">${paid.length} students</div></div><div class="fa" style="color:var(--em)">${fmt(paid.reduce((a,x)=>a+x.netFee,0))}</div></div>
    <div class="fi"><div class="fd2" style="background:var(--sk)"></div><div><div class="fn2">Partial Payment</div><div class="fsb">${partial.length} students · ₹${partial.reduce((a,x)=>a+(x.netFee-x.paidAmt),0).toLocaleString()} still due</div></div><div class="fa" style="color:var(--sk)">${fmt(partial.reduce((a,x)=>a+x.paidAmt,0))}</div></div>
    <div class="fi"><div class="fd2" style="background:var(--gd)"></div><div><div class="fn2">Pending</div><div class="fsb">${pending.length} students</div></div><div class="fa" style="color:var(--gd)">${fmt(pending.reduce((a,x)=>a+x.netFee,0))}</div></div>
    <div class="fi"><div class="fd2" style="background:var(--ro)"></div><div><div class="fn2">Overdue</div><div class="fsb">${overdue.length} students &gt;7 days</div></div><div class="fa" style="color:var(--ro)">${fmt(overdue.reduce((a,x)=>a+x.netFee,0))}</div></div>
    <div class="fi"><div class="fd2" style="background:var(--or)"></div><div><div class="fn2">Discounts</div><div class="fsb">${s.filter(x=>x.baseFee>x.netFee).length} students</div></div><div class="fa" style="color:var(--or)">${fmt(totalDiscount)}</div></div>
    <div style="margin-top:6px"><div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:4px;font-family:var(--fm)"><span style="color:var(--tx3)">Collection Rate</span><span style="color:var(--em);font-weight:700">${s.length?Math.round((paid.length+partial.length)/s.length*100):0}%</span></div>
    <div class="prg"><div class="prf" style="width:${s.length?Math.round((paid.length+partial.length)/s.length*100):0}%;background:linear-gradient(90deg,var(--em),#4ead82)"></div></div></div>
  </div></div>`;

        // ── RECENT STUDENTS TABLE ──
        const recent=[...s].sort((a,b)=>b.id.localeCompare(a.id)).slice(0,15);
        document.getElementById('dashStuTable').innerHTML=recent.map(x=>{
            const bal=x.netFee-x.paidAmt;
            const rowClass=x.feeStatus==='overdue'?'fee-due-row':x.feeStatus==='partial'||x.feeStatus==='pending'?'fee-partial-row':'';
            return `<tr class="${rowClass}">
      <td><div class="si"><div class="sav" style="background:${x.color}">${((x.fname||"?")[0]+((x.lname||"")[0]||"")).toUpperCase()}</div><div><div style="font-weight:600;font-size:12.5px;cursor:pointer;color:var(--ac)" onclick="openStudentProfile('${x.id}')">${x.fname||""} ${x.lname||""}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">#${x.id}</div></div></div></td>
      <td>${bTag(x.batchId)}</td>
      <td>${x.seat?`<span style="font-family:var(--fm);font-size:11px;font-weight:600">${x.seat}</span>`:'<span style="color:var(--tx3)">—</span>'}${x.feeStatus==='overdue'?'<span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--ro);margin-left:4px"></span>':x.feeStatus==='pending'||x.feeStatus==='partial'?'<span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--or);margin-left:4px"></span>':''}</td>
      <td><span style="font-family:var(--fm);font-weight:700">₹${x.netFee}</span>${x.baseFee>x.netFee?`<div style="font-size:9px;color:var(--or);display:flex;align-items:center;gap:2px"><span class="mi" style="font-size:11px">redeem</span>-₹${x.baseFee-x.netFee}</div>`:''}</td>
      <td><span style="font-family:var(--fm);font-weight:700;color:var(--em)">₹${x.paidAmt}</span></td>
      <td>${bal>0?`<span class="fee-bal-badge">₹${bal} DUE</span>`:`<span style="color:var(--em);font-size:11px">✓</span>`}</td>
      <td><span class="tag ${x.feeStatus==='paid'?'tpd':x.feeStatus==='partial'?'tpart':x.feeStatus==='pending'?'tpn':'tod'}"><span class="mi" style="font-size:12px">${x.feeStatus==='paid'?'check_circle':x.feeStatus==='partial'?'incomplete_circle':x.feeStatus==='pending'?'schedule':'error'}</span>${x.feeStatus==='paid'?'Paid':x.feeStatus==='partial'?'Partial':x.feeStatus==='pending'?'Pending':'Overdue'}</span></td>
      <td><button class="btn bwa" style="font-size:10px;padding:3px 7px" onclick="waQuick('${x.id}','${x.feeStatus==='paid'?'fee_receipt':x.feeStatus==='partial'?'partial_payment':x.feeStatus==='overdue'?'fee_overdue':'fee_due'}')"><span class="mi sm">chat</span></button></td>
    </tr>`;
        }).join('');

        // ── LIVE ACTIVITY FEED ──
        const actEl = document.getElementById('dashLiveAct');
        if (actEl) {
            if (DB.activities.length === 0) {
                actEl.innerHTML = '<div style="padding:20px;text-align:center;color:var(--tx3);font-size:12px">No recent activity</div>';
            } else {
                actEl.innerHTML = DB.activities.slice(0,12).map((a,i) => `
        <div class="act-it" style="padding:8px 16px;animation:fuUp .3s ease ${i*0.04}s both">
          <div class="act-d" style="background:${a.bg||'rgba(61,111,240,.1)'}">${a.icon||'<span class="mi sm" style="color:var(--tx3)">notifications</span>'}</div>
          <div style="flex:1;min-width:0">
            <div class="act-tx" style="font-size:11.5px;line-height:1.4">${a.text}</div>
            <div class="act-tm">${a.time||'Just now'}</div>
          </div>
        </div>`).join('');
            }
            document.getElementById('liveActTime').textContent =
                DB.activities.length ? DB.activities[0].time || 'Just now' : '—';
        }

        // ── REAL DONUT — calculated from actual data ──
        const totalStudents = s.length || 1;
        const paidAmt   = paid.reduce((a,x)=>a+x.netFee,0);
        const partialAmt= partial.reduce((a,x)=>a+x.paidAmt,0);
        const overdueAmt= overdue.reduce((a,x)=>a+x.netFee,0);
        const pendingAmt= pending.reduce((a,x)=>a+x.netFee,0);
        const grandTotal= paidAmt + partialAmt + overdueAmt + pendingAmt || 1;
        const circ = 2 * Math.PI * 34; // circumference for r=34

        function arcDash(pct, offset) {
            const len = circ * pct;
            return { dash: `${len.toFixed(1)} ${(circ-len).toFixed(1)}`, offset: (-offset).toFixed(1) };
        }
        const p1=paidAmt/grandTotal, p2=partialAmt/grandTotal,
            p3=overdueAmt/grandTotal, p4=pendingAmt/grandTotal;
        const off1=0, off2=circ*p1, off3=circ*(p1+p2), off4=circ*(p1+p2+p3);

        const a1=arcDash(p1,off1),a2=arcDash(p2,off2),a3=arcDash(p3,off3),a4=arcDash(p4,off4);
        const setArc = (id,d,o) => { const el=document.getElementById(id); if(el){el.setAttribute('stroke-dasharray',d.dash);el.setAttribute('stroke-dashoffset',o);} };
        setArc('donutArc1',a1,a1.offset);
        setArc('donutArc2',a2,a2.offset);
        setArc('donutArc3',a3,a3.offset);
        setArc('donutArc4',a4,a4.offset);
        document.getElementById('donutC').textContent = fmt(totalRev);
        document.getElementById('donutSub').textContent = 'collected';
        const pct = (v,t) => t>0?Math.round(v/t*100)+'%':'0%';
        const setSafe=(id,v)=>{const el=document.getElementById(id);if(el)el.textContent=v;};
        setSafe('revPct1', pct(paidAmt,grandTotal));
        setSafe('revPct2', pct(partialAmt,grandTotal));
        setSafe('revPct3', pct(overdueAmt,grandTotal));
        setSafe('revPct4', pct(pendingAmt,grandTotal));

        // ── WEEKLY CHART — last 4 weeks from invoices ──
        const now = new Date();
        const weekTotals = [0,0,0,0];
        const liveStudentIds = new Set(DB.students.map(s=>s.id));
        DB.invoices.filter(i=>liveStudentIds.has(i.studentId)).forEach(inv => {
            const d = new Date(inv.date);
            const diffDays = Math.floor((now - d) / 86400000);
            const wk = Math.floor(diffDays / 7);
            if (wk >= 0 && wk < 4) weekTotals[3 - wk] += (inv.amount || 0);
        });
        if (weekTotals.every(v=>v===0)) weekTotals[3] = totalRev;
        const wMax = Math.max(...weekTotals, 1);
        document.getElementById('weekChart').innerHTML = weekTotals.map((v,i) =>
            `<div class="cbar" style="flex:1;height:${Math.round(v/wMax*100)}%;background:var(--ac);opacity:${i===3?1:.5};border-radius:3px 3px 0 0"><div class="tt">₹${v.toLocaleString()}</div></div>`
        ).join('');

        renderCal();
    }

    function renderCal(){
        const d = calDate;
        const titleEl = document.getElementById('calTitle');
        if (titleEl) titleEl.textContent = d.toLocaleDateString('en-IN',{month:'long',year:'numeric'});
        const days = ['Su','Mo','Tu','We','Th','Fr','Sa'];
        let h = days.map(day=>`<div class="cal-dl">${day}</div>`).join('');
        const first = new Date(d.getFullYear(), d.getMonth(), 1).getDay();
        for(let i=0;i<first;i++) h+=`<div class="cal-d empty"></div>`;
        const dim  = new Date(d.getFullYear(), d.getMonth()+1, 0).getDate();
        const today = new Date(); today.setHours(0,0,0,0);

        // Build a map: day → students due that day
        const dueMap = {};
        DB.students.forEach(s => {
            if (!s.dueDate) return;
            const dd = new Date(s.dueDate);
            if (dd.getFullYear()===d.getFullYear() && dd.getMonth()===d.getMonth()) {
                const day = dd.getDate();
                if (!dueMap[day]) dueMap[day] = [];
                dueMap[day].push(s);
            }
        });

        for(let i=1;i<=dim;i++){
            const thisDate = new Date(d.getFullYear(), d.getMonth(), i);
            thisDate.setHours(0,0,0,0);
            const isToday = thisDate.getTime() === today.getTime();
            const hasDue  = dueMap[i] && dueMap[i].length > 0;
            const hasOD   = hasDue && dueMap[i].some(s=>s.feeStatus==='overdue');
            let cls = isToday ? 'today' : '';
            let extra = '';
            if (hasDue && !isToday) {
                cls = hasOD ? 'event' : 'event';
                const dotColor = hasOD ? 'var(--ro)' : 'var(--gd)';
                extra = `<span style="position:absolute;bottom:1px;left:50%;transform:translateX(-50%);width:4px;height:4px;border-radius:50%;background:${dotColor}"></span>`;
            }
            h += `<div class="cal-d ${cls}" style="position:relative" title="${hasDue?dueMap[i].map(s=>s.fname+' '+s.lname).join(', '):''}">${i}${extra}</div>`;
        }
        const calEl = document.getElementById('miniCal');
        if (calEl) calEl.innerHTML = h;

        // Upcoming due dates legend (next 5 students due this month)
        const legEl = document.getElementById('calDueLegend');
        if (legEl) {
            const upcoming = DB.students
                .filter(s=>s.dueDate)
                .map(s=>({s, dd:new Date(s.dueDate)}))
                .filter(({dd})=>dd>=today)
                .sort((a,b)=>a.dd-b.dd)
                .slice(0,4);
            legEl.innerHTML = upcoming.length
                ? upcoming.map(({s,dd})=>{
                    const diff = Math.round((dd-today)/86400000);
                    const col  = diff===0?'var(--ro)':diff<=3?'var(--or)':diff<=7?'var(--gd)':'var(--tx3)';
                    return `<div style="display:flex;align-items:center;gap:8px;padding:5px 0;border-bottom:1px solid var(--br)">
            <div style="width:7px;height:7px;border-radius:50%;background:${col};flex-shrink:0"></div>
            <span style="flex:1;font-size:12px;font-weight:600;color:var(--tx2);overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${s.fname} ${s.lname}</span>
            <span style="font-family:var(--fm);font-size:10px;font-weight:800;color:${col};white-space:nowrap;background:${col}18;padding:2px 7px;border-radius:5px">${diff===0?'Today':diff===1?'Tomorrow':'in '+diff+'d'}</span>
          </div>`;
                }).join('')
                : '<div style="font-size:11px;color:var(--tx3)">No upcoming dues</div>';
        }

        const prevBtn = document.getElementById('calPrev');
        const nextBtn = document.getElementById('calNext');
        if (prevBtn) prevBtn.onclick = ()=>{calDate=new Date(calDate.getFullYear(),calDate.getMonth()-1,1);renderCal();};
        if (nextBtn) nextBtn.onclick = ()=>{calDate=new Date(calDate.getFullYear(),calDate.getMonth()+1,1);renderCal();};
    }

    // ═══ STUDENTS ═══
    let stuPage=1, stuFilterVal='all', stuSearchVal='', stuPerPage=10;
    function renderStudents(){
        let list=DB.students.filter(x=>{
            const mF=stuFilterVal==='all'||x.feeStatus===stuFilterVal;
            const mS=!stuSearchVal||`${x.fname} ${x.lname} ${x.id} ${x.phone}`.toLowerCase().includes(stuSearchVal.toLowerCase());
            return mF&&mS;
        });
        document.getElementById('stuCount2').textContent=`${list.length} student(s)`;
        const pp=stuPerPage,total=list.length,pages=Math.ceil(total/pp)||1;
        stuPage=Math.min(stuPage,pages);
        const sl=list.slice((stuPage-1)*pp,stuPage*pp);
        document.getElementById('stuTable').innerHTML=sl.map(x=>{
            const bal=x.netFee-x.paidAmt;
            const discTxt=x.baseFee>x.netFee?`<span class="tag tor" style="font-size:9px">🎁-₹${x.baseFee-x.netFee}</span>`:'<span style="color:var(--tx3);font-size:10px">—</span>';
            const rowClass=x.feeStatus==='overdue'?'fee-due-row':x.feeStatus==='partial'||x.feeStatus==='pending'?'fee-partial-row':'';
            return `<tr class="${rowClass}">
      <td><div class="si"><div class="sav" style="background:${x.color}">${((x.fname||"?")[0]+((x.lname||"")[0]||"")).toUpperCase()}</div><div><div style="font-weight:600;font-size:12.5px;cursor:pointer;color:var(--ac)" onclick="openStudentProfile('${x.id}')">${x.fname||""} ${x.lname||""}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">#${x.id}</div></div></div></td>
      <td>${bTag(x.batchId)}</td>
      <td><span style="font-family:var(--fm);font-size:11px">${x.seat||'—'}</span>${x.feeStatus==='overdue'?'🔴':x.feeStatus!=='paid'?'🟠':''}</td>
      <td>${x.seatType==='ac'?'<span class="tag tac" style="font-size:9px">❄ AC</span>':'<span style="font-size:10px;color:var(--tx3)">Non-AC</span>'}</td>
      <td><span style="font-family:var(--fm);font-weight:700">₹${x.baseFee}</span></td>
      <td>${discTxt}${x.discount?.reason?`<div style="font-size:9px;color:var(--tx3)">${x.discount.reason}</div>`:''}</td>
      <td><span style="font-family:var(--fm);font-weight:700;color:var(--em)">₹${x.netFee}</span></td>
      <td><span style="font-family:var(--fm);font-weight:700;color:var(--em)">₹${x.paidAmt}</span></td>
      <td>${bal>0?`<span class="fee-bal-badge">₹${bal}</span>`:''}</td>
      <td><span class="tag ${x.feeStatus==='paid'?'tpd':x.feeStatus==='partial'?'tpart':x.feeStatus==='pending'?'tpn':'tod'}">${x.feeStatus==='paid'?'✓ Paid':x.feeStatus==='partial'?'◑ Partial':x.feeStatus==='pending'?'⏳ Pending':'🚨 Overdue'}</span></td>
      <td><span style="font-size:10.5px;font-family:var(--fm);color:${x.feeStatus==='overdue'?'var(--ro)':x.feeStatus==='pending'?'var(--gd)':'var(--tx3)'}">${fmtDate(x.dueDate)}</span></td>
      <td><div style="display:flex;align-items:center;gap:4px">
        ${x.feeStatus!=='paid'&&canDo('collect_fee')?`<button class="btn bp" data-action="collect_fee" style="font-size:10px;padding:3px 7px" onclick="qCollect('${x.id}')">Collect</button>`:''}
        <button class="act-btn" onclick="toggleActMenu(event,'${x.id}',this)" aria-label="More actions" title="More actions"><span class="mi sm">more_vert</span></button>
      </div></td>
    </tr>`;
        }).join('')||'<tr><td colspan="12"><div class="empty"><div class="ei">👨‍🎓</div><div class="et">No students</div></div></td></tr>';
        document.getElementById('stuPagI').textContent=`${sl.length} of ${total}`;
        document.getElementById('stuPagB').innerHTML=pagerNumbersHtml(stuPage,pages,'stuPage','renderStudents');
        document.getElementById('stuPagPrev').disabled = stuPage<=1;
        document.getElementById('stuPagNext').disabled = stuPage>=pages;
    }
    function stuPgStep(d){ stuPage+=d; renderStudents(); }

    // ═══ Shared smart pager number strip (page 1 … n-1 n n+1 … last) ═══
    function pagerNumbersHtml(current,pages,varName,renderFn){
        const nums=[];
        if(pages<=7){ for(let i=1;i<=pages;i++) nums.push(i); }
        else{
            nums.push(1);
            if(current>3) nums.push('…');
            for(let i=Math.max(2,current-1); i<=Math.min(pages-1,current+1); i++) nums.push(i);
            if(current<pages-2) nums.push('…');
            nums.push(pages);
        }
        return nums.map(n=> n==='…'
            ? `<span class="pg-dots">…</span>`
            : `<button class="pb2 ${n===current?'active':''}" onclick="${varName}=${n};${renderFn}()">${n}</button>`
        ).join('');
    }

    // ═══ Row action dropdown menu (icon + text, portal-based) ═══
    function toggleActMenu(ev,id,btnEl){
        ev.stopPropagation();
        const portal=document.getElementById('actMenuPortal');
        const wasOpenForThis = portal.classList.contains('open') && portal.dataset.forId===id;
        closeActMenu();
        if(wasOpenForThis) return;
        const x=DB.students.find(s=>s.id===id);
        if(!x) return;
        const waType=x.feeStatus==='paid'?'fee_receipt':x.feeStatus==='partial'?'partial_payment':x.feeStatus==='overdue'?'fee_overdue':'fee_due';
        let items='';
        items+=`<button class="act-item" onclick="closeActMenu();openStudentProfile('${id}')"><span class="mi sm">person</span>View Profile</button>`;
        items+=`<button class="act-item" onclick="closeActMenu();showStudentQR('${id}')"><span class="mi sm">qr_code</span>Student QR Code</button>`;
        items+=`<button class="act-item" onclick="closeActMenu();waQuick('${id}','${waType}')"><span class="mi sm">chat</span>Send WhatsApp</button>`;
        if(x.feeStatus!=='paid'){
            items+=`<button class="act-item" onclick="closeActMenu();sendUpiLink('${id}')"><span class="mi sm">qr_code_2</span>Send UPI Link</button>`;
        }
        if(canDo('delete_student')){
            items+=`<div class="act-sep"></div><button class="act-item danger" onclick="closeActMenu();delStu('${id}')"><span class="mi sm">delete</span>Remove Student</button>`;
        }
        portal.innerHTML=items;
        portal.dataset.forId=id;
        portal.style.display='flex';
        const r=btnEl.getBoundingClientRect();
        const mh=portal.offsetHeight, mw=portal.offsetWidth;
        let top=r.bottom+4;
        if(top+mh>window.innerHeight-8) top=Math.max(8,r.top-mh-4);
        let left=r.right-mw;
        if(left<8) left=8;
        portal.style.top=top+'px';
        portal.style.left=left+'px';
        portal.classList.add('open');
        btnEl.classList.add('active');
        window._actMenuBtn=btnEl;
    }
    function closeActMenu(){
        const portal=document.getElementById('actMenuPortal');
        portal.classList.remove('open');
        portal.style.display='none';
        delete portal.dataset.forId;
        if(window._actMenuBtn){window._actMenuBtn.classList.remove('active');window._actMenuBtn=null;}
    }
    document.addEventListener('click',closeActMenu);
    window.addEventListener('resize',closeActMenu);
    document.addEventListener('scroll',closeActMenu,true);
    function stuSrch(v){stuSearchVal=v;stuPage=1;renderStudents();}
    function stuFilt(f,el){stuFilterVal=f;stuPage=1;document.querySelectorAll('#stuTabs .tab').forEach(t=>t.classList.remove('active'));el.classList.add('active');renderStudents();}
    function qCollect(id) {
        populateFeeModal(id);
        const pdEl = document.getElementById('cf-paid-date');
        if (pdEl) pdEl.value = new Date().toISOString().slice(0, 10);
        openM('mCollectFee');
    }
    function delStu(id){if(!confirm('Remove?'))return;DB.students=DB.students.filter(x=>x.id!==id);toast('Removed','wn');renderStudents();updateBadges();}
    // ═══ STUDENT PROFILE ═══
    // ── Biometric & gate block in the student profile ──
    function spDeviceNo(s){
        if (s.deviceNo) return s.deviceNo;
        const m = String(s.id).match(/(\d+)$/);
        return m ? String(parseInt(m[1], 10)) : '';
    }
    function spTodayIso(){
        const t = new Date();
        return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0');
    }
    function spRenderBio(s){
        document.getElementById('spDevNoTxt').textContent = spDeviceNo(s) || '—';
        document.getElementById('spDevNoBox').style.display = 'none';
        // Gate uses the same rule as the renewal page
        const g = (typeof renGateOf === 'function' && typeof renStatus === 'function') ? renGateOf({ st: renStatus(s) }) : 'allowed';
        const gl = { allowed: ['Allowed', 'tpd'], locked: ['Locked', 'tpart'], blocked: ['Blocked', 'tod'] }[g] || ['Allowed', 'tpd'];
        const gEl = document.getElementById('spGate');
        gEl.className = 'tag ' + gl[1];
        gEl.textContent = gl[0];
        document.getElementById('spBioToday').textContent = 'Loading…';
        document.getElementById('spBioLast').textContent = '—';
        apiGet('get_biometric_punches', { date: spTodayIso() }).then(res => {
            if (profileStudentId !== s.id) return;   // another profile was opened meanwhile
            const mine = (res.punches || []).filter(p => p.student_id === s.id);
            const last = mine[mine.length - 1];
            document.getElementById('spBioToday').textContent = mine.length ? `${mine.length} punch${mine.length === 1 ? '' : 'es'} today` : 'No punch today';
            document.getElementById('spBioLast').textContent = last
                ? `${last.punch_type === 'check_out' ? 'Out' : 'In'} at ${String(last.punch_time).slice(11, 16)} · ${last.serial_number}`
                : '—';
        }).catch(() => { document.getElementById('spBioToday').textContent = 'Could not load punches'; });
    }
    function spDevNoEditOpen(){
        const s = DB.students.find(x => x.id === profileStudentId); if (!s) return;
        const box = document.getElementById('spDevNoBox');
        document.getElementById('spDevNoInput').value = spDeviceNo(s);
        box.style.display = 'flex';
        document.getElementById('spDevNoInput').focus();
    }
    function spDevNoEditClose(){ document.getElementById('spDevNoBox').style.display = 'none'; }
    async function spDevNoSave(){
        const s = DB.students.find(x => x.id === profileStudentId); if (!s) return;
        const v = document.getElementById('spDevNoInput').value.trim();
        if (!/^[0-9A-Za-z]{1,32}$/.test(v)) return toast('Use 1–32 letters or digits, no spaces', 'wn');
        const res = await apiPost('set_device_no', { id: s.id, device_no: v });
        if (res.error) return toast(res.error, 'wn');
        s.deviceNo = v;
        spRenderBio(s);
        toast('Device Employee No. saved', 'ok');
    }

    let profileStudentId = null;
    let profileEditMode = false;

    function openStudentProfile(id) {
        const s = DB.students.find(x => x.id === id);
        if (!s) return;
        profileStudentId = id;
        profileEditMode  = false;

        const fmtD2 = d => d ? new Date(d).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}) : null;

        // ── Header ────────────────────────────────────────────────────────
        document.getElementById('spHeaderName').textContent = s.fname + ' ' + s.lname;
        document.getElementById('spHeaderId').textContent   = '#' + s.id;
        document.getElementById('spAv').textContent         = ((s.fname?.[0]||'') + (s.lname?.[0]||'')).toUpperCase();
        document.getElementById('spAv').style.background    = s.color || '#3d6ff0';
        spRenderBio(s);

        // ── Left banner ───────────────────────────────────────────────────
        const leftBanner = document.getElementById('spLeftBanner');
        const leftInfo   = document.getElementById('spLeftInfo');
        if (s.leaveDate) {
            leftBanner.classList.add('show');
            leftInfo.textContent = `Left on ${fmtD2(s.leaveDate)}${s.leaveReason ? ' — ' + s.leaveReason : ''}`;
        } else {
            leftBanner.classList.remove('show');
        }

        // ── Fee bar ───────────────────────────────────────────────────────
        const bal = Math.max(0, s.netFee - s.paidAmt);
        const pct = s.netFee > 0 ? Math.round(s.paidAmt / s.netFee * 100) : 0;
        document.getElementById('spFeeFill').style.width = pct + '%';
        document.getElementById('spPaidLbl').textContent  = 'Paid ₹' + s.paidAmt.toLocaleString('en-IN');
        document.getElementById('spDueLbl').textContent   = 'Balance ₹' + bal.toLocaleString('en-IN');
        document.getElementById('spNetFee').textContent   = '₹' + s.netFee.toLocaleString('en-IN');

        // Balance pill
        const pill = document.getElementById('spBalancePill');
        if (bal > 0) {
            pill.className = 'sp-balance-pill due';
            pill.textContent = '₹' + bal.toLocaleString('en-IN') + ' pending';
        } else {
            pill.className = 'sp-balance-pill clear';
            pill.textContent = '✓ Fully Paid';
        }

        // Fee tag
        const feeTagEl = document.getElementById('spFeeTag');
        const feeMap   = { paid:['tpd','✓ Paid'], partial:['tpart','◑ Partial'], pending:['tpn','⏳ Pending'], overdue:['tod','🚨 Overdue'] };
        feeTagEl.className   = 'tag ' + (feeMap[s.feeStatus]?.[0] || 'tpn');
        feeTagEl.textContent = feeMap[s.feeStatus]?.[1] || s.feeStatus;

        // Last paid date — from most recent invoice
        const stuInvs   = DB.invoices.filter(i => i.studentId === id).sort((a,b) => (b.paidDate||b.date||'').localeCompare(a.paidDate||a.date||''));
        const lastPaidEl = document.getElementById('spLastPaid');
        lastPaidEl.textContent = stuInvs.length && stuInvs[0].paidDate ? fmtD2(stuInvs[0].paidDate) : '—';

        // ── Placement ─────────────────────────────────────────────────────
        const b = DB.batches.find(x => x.id === s.batchId);
        document.getElementById('spBatchDisp').innerHTML = b
            ? `<span class="tag ${b.name.includes('Morning')||b.name.includes('Early')?'tpn':b.name.includes('Evening')?'tis':b.name.includes('Night')?'tac':'tav'}">${b.name}</span>`
            : '<span style="color:var(--tx3)">—</span>';
        document.getElementById('spSeatNum').textContent         = s.seat || '—';
        document.getElementById('spSeatChip').title              = s.seat ? 'Click to change seat' : 'Click to allocate seat';
        document.getElementById('spSeatTypeDisp').innerHTML      = s.seatType === 'ac'
            ? '<span class="tag tac" style="font-size:10px">❄ AC</span>'
            : '<span style="font-size:11px;color:var(--tx2)">Non-AC</span>';
        document.getElementById('spJoinDate').textContent        = s.joinDate || '—';

        // ── Personal ──────────────────────────────────────────────────────
        document.getElementById('spFname').textContent  = s.fname;
        document.getElementById('spLname').textContent  = s.lname;
        document.getElementById('spCourse').textContent = s.course || '—';
        document.getElementById('spAddr').textContent   = s.addr   || '—';
        document.getElementById('spEmail').textContent  = s.email  || '—';

        // Phone — tap-to-call link in view mode
        const phoneEl = document.getElementById('spPhone');
        if (!profileEditMode && s.phone) {
            phoneEl.innerHTML = `<a href="tel:${s.phone}" class="sp-phone-link">
                <span class="mi sm" style="font-size:13px;color:var(--ac)">call</span>${s.phone}
                <a href="https://wa.me/${s.phone.replace(/\D/g,'')}" target="_blank" class="sp-phone-link" style="margin-left:6px;font-size:11px;color:#25d366" title="Open in WhatsApp">
                    <span class="mi sm">chat</span>
                </a>
            </a>`;
        } else {
            phoneEl.textContent = s.phone || '—';
        }

        // ── Fee Details ───────────────────────────────────────────────────
        document.getElementById('spBaseFee').textContent  = '₹' + (s.baseFee || 0).toLocaleString('en-IN');
        document.getElementById('spDiscount').textContent = s.baseFee > s.netFee
            ? '₹' + (s.baseFee - s.netFee).toLocaleString('en-IN') + (s.discount?.reason ? ' — ' + s.discount.reason : '')
            : '—';
        document.getElementById('spPaidAmt').textContent  = '₹' + (s.paidAmt || 0).toLocaleString('en-IN');
        document.getElementById('spDueDate').textContent  = fmtDate(s.dueDate);

        // ── Payment History ───────────────────────────────────────────────
        const histEl   = document.getElementById('spPayHistory');
        const modeColors = { Cash:'#10b981', Online:'#3b82f6', UPI:'#8b5cf6', Cheque:'#f59e0b', NEFT:'#06b6d4', IMPS:'#ec4899' };
        if (stuInvs.length) {
            const MAX_SHOW = 6;
            const shown    = stuInvs.slice(0, MAX_SHOW);
            histEl.innerHTML = shown.map(inv => {
                const dotClr  = inv.status === 'paid' ? '#10b981' : inv.status === 'partial' ? '#f59e0b' : '#ef4444';
                const modeClr = Object.entries(modeColors).find(([k]) => (inv.mode||'').includes(k))?.[1] || '#64748b';
                const disc    = (inv.paymentDiscount || 0) + (inv.discount > 0 && inv.paidAmt === inv.netFee ? 0 : 0);
                return `<div class="sp-hist-row">
                    <div class="sp-hist-dot" style="background:${dotClr}"></div>
                    <div>
                        <div style="font-weight:600;font-size:12px">${inv.type || 'Monthly Fee'}</div>
                        <div style="font-size:10px;color:var(--tx3);margin-top:1px">${fmtD2(inv.paidDate||inv.date)||'—'} · <span style="color:${modeClr};font-weight:600">${inv.mode||'—'}</span>${inv.remarks ? ' · <em style="color:var(--tx3)">' + inv.remarks + '</em>' : ''}</div>
                    </div>
                    <div style="text-align:right">
                        <div style="font-weight:700;font-size:13px;color:var(--em)">₹${(+inv.paidAmt||0).toLocaleString('en-IN')}</div>
                        ${inv.paymentDiscount > 0 ? `<div style="font-size:9px;color:#f59e0b">-₹${inv.paymentDiscount} disc</div>` : ''}
                    </div>
                    <div><span class="tag ${inv.status==='paid'?'tpd':inv.status==='partial'?'tpart':'tpn'}" style="font-size:9px">${inv.status}</span></div>
                </div>`;
            }).join('');
            if (stuInvs.length > MAX_SHOW) {
                histEl.innerHTML += `<div style="text-align:center;padding:6px;font-size:11px;color:var(--tx3)">+ ${stuInvs.length - MAX_SHOW} more payments</div>`;
            }
        } else {
            histEl.innerHTML = `<div style="text-align:center;padding:14px;color:var(--tx3);font-size:12px">No payment records yet</div>`;
        }

        // ── Quick action buttons ──────────────────────────────────────────
        document.getElementById('spCollectBtn').onclick = () => { closeM('mStudentProfile'); qCollect(id); };
        document.getElementById('spWaBtn').onclick      = () => { closeM('mStudentProfile'); setTimeout(() => waQuick(id, s.feeStatus==='paid'?'fee_receipt':s.feeStatus==='overdue'?'fee_overdue':'fee_due'), 200); };
        const _upiProfBtn = document.getElementById('spUpiBtn');
        if (_upiProfBtn) {
            _upiProfBtn.style.display = s.feeStatus !== 'paid' ? '' : 'none';
            _upiProfBtn.onclick = () => { closeM('mStudentProfile'); setTimeout(() => sendUpiLink(id), 200); };
        }
        document.getElementById('spDelBtn').onclick = () => { closeM('mStudentProfile'); delStu(id); };
        const _mlBtn = document.getElementById('spMarkLeftBtn');
        if (_mlBtn) {
            _mlBtn.onclick = () => openMarkLeft(id);
            // Show/hide mark left based on whether already left
            _mlBtn.style.display = s.leaveDate ? 'none' : '';
        }

        // ── Edit toggle reset ─────────────────────────────────────────────
        document.getElementById('spEditToggle').classList.remove('on');
        document.getElementById('spEditToggle').textContent = '✏ Edit';
        document.getElementById('spSaveFooter').style.display = 'none';
        ['spFname','spLname','spPhone','spEmail','spCourse','spAddr'].forEach(id2 => {
            const el = document.getElementById(id2);
            el.contentEditable = 'false';
            el.classList.remove('editable');
        });

        openM('mStudentProfile');
    }

    function toggleProfileEdit() {
        profileEditMode = !profileEditMode;
        const toggle = document.getElementById('spEditToggle');
        const footer = document.getElementById('spSaveFooter');
        const fields = ['spFname','spLname','spPhone','spEmail','spCourse','spAddr'];
        if (profileEditMode) {
            toggle.classList.add('on');
            toggle.textContent = '✏ Editing…';
            footer.style.display = 'flex';
            // Phone: strip link HTML → plain text so contenteditable works cleanly
            const phoneEl = document.getElementById('spPhone');
            const s = DB.students.find(x => x.id === profileStudentId);
            if (s) phoneEl.textContent = s.phone || '';
            fields.forEach(id2 => {
                const el = document.getElementById(id2);
                el.contentEditable = 'true';
                el.classList.add('editable');
            });
            document.getElementById('spFname').focus();
        } else {
            cancelProfileEdit();
        }
    }

    function cancelProfileEdit() {
        profileEditMode = false;
        const toggle = document.getElementById('spEditToggle');
        toggle.classList.remove('on');
        toggle.textContent = '✏ Edit';
        document.getElementById('spSaveFooter').style.display = 'none';
        ['spFname','spLname','spPhone','spEmail','spCourse','spAddr'].forEach(id2 => {
            const el = document.getElementById(id2);
            el.contentEditable = 'false';
            el.classList.remove('editable');
        });
        // Re-render original values
        openStudentProfile(profileStudentId);
    }

    async function saveProfileEdit() {
        const s = DB.students.find(x => x.id === profileStudentId);
        if (!s) return;
        const get = id2 => document.getElementById(id2).textContent.trim();
        s.fname  = get('spFname')  || s.fname;
        s.lname  = get('spLname')  || s.lname;
        s.phone  = get('spPhone');
        s.email  = get('spEmail');
        s.course = get('spCourse');
        s.addr   = get('spAddr');
        addActivity('✏', 'rgba(74,124,111,.14)', `Profile updated → <strong>${s.fname} ${s.lname}</strong>`);
        toast('Profile saved!', 'ok');
        renderStudents();
        // Re-open in view mode immediately with local data
        profileEditMode = false;
        openStudentProfile(profileStudentId);
        // Persist to server in background
        try {
            await apiPost('update_student', {
                id:     s.id,
                fname:  s.fname,
                lname:  s.lname,
                phone:  s.phone  || '',
                email:  s.email  || '',
                course: s.course || '',
                addr:   s.addr   || ''
            });
        } catch(e) {
            // API unavailable — changes kept in local session
        }
    }

    function openAllocFromProfile() {
        const s = DB.students.find(x => x.id === profileStudentId);
        closeM('mStudentProfile');
        setTimeout(() => {
            openM('mAllocSeat');
            if (s) {
                document.getElementById('as-stu').value = s.id;
                if (s.batchId) {
                    document.getElementById('as-bt').value = s.batchId;
                    populateAllocSeats(s.seat || '');
                }
            }
        }, 200);
    }

    // ═══ SEAT CLICK — OPEN ALLOC WITH PREFILL ═══
    function openAllocSeatPrefilled(batchId, seatNum) {
        openM('mAllocSeat');
        setTimeout(() => {
            document.getElementById('as-bt').value = batchId;
            populateAllocSeats(seatNum);
        }, 50);
    }

    // ═══ WHATSAPP QR CONNECT ═══
    let waSessionMsgCount = 0;

    function openM_waQR() { openM('mWaQR'); initWaQR(); }

    function initWaQR() {
        const num = DB.settings?.waNumber || '';
        document.getElementById('waConnNum').value = num ? '+' + num : '';
        document.getElementById('waConnMsgCount').textContent = waSessionMsgCount + ' messages this session';
        generateWaQR();
    }

    function generateWaQR() {
        const canvas = document.getElementById('waQRCanvas');
        const ctx = canvas.getContext('2d');
        const size = 150;
        // Draw a realistic-looking QR code pattern
        ctx.clearRect(0, 0, size, size);
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, size, size);
        // Use a seeded random for consistent pattern
        const seed = Date.now() % 10000;
        const rng = (n) => { let x = Math.sin(n + seed) * 10000; return x - Math.floor(x); };
        const cellSize = 5;
        const cols = Math.floor(size / cellSize);
        ctx.fillStyle = '#000';
        // Draw QR-like finder patterns (corners)
        const drawFinder = (ox, oy) => {
            ctx.fillStyle = '#000';
            ctx.fillRect(ox, oy, 35, 35);
            ctx.fillStyle = '#fff';
            ctx.fillRect(ox+5, oy+5, 25, 25);
            ctx.fillStyle = '#000';
            ctx.fillRect(ox+10, oy+10, 15, 15);
        };
        drawFinder(5, 5);
        drawFinder(size-40, 5);
        drawFinder(5, size-40);
        // Random data cells
        for (let r = 0; r < cols; r++) {
            for (let c = 0; c < cols; c++) {
                const x = c * cellSize, y = r * cellSize;
                // Skip finder pattern areas
                if ((x < 40 && y < 40) || (x > size-45 && y < 40) || (x < 40 && y > size-45)) continue;
                if (rng(r * cols + c) > 0.55) {
                    ctx.fillStyle = '#000';
                    ctx.fillRect(x, y, cellSize-0.5, cellSize-0.5);
                }
            }
        }
        // Add WA logo in center
        ctx.fillStyle = 'rgba(255,255,255,0.92)';
        ctx.beginPath();
        ctx.arc(size/2, size/2, 14, 0, Math.PI*2);
        ctx.fill();
        ctx.font = '18px serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('💬', size/2, size/2);

        document.getElementById('waQRStatus').textContent = 'Scan with WhatsApp · ' + new Date().toLocaleTimeString();
    }

    function refreshWaQR() {
        document.getElementById('waQRStatus').textContent = 'Refreshing…';
        setTimeout(generateWaQR, 400);
    }

    function saveWaNumber() {
        const val = document.getElementById('waConnNum').value.replace(/\D/g, '');
        if (!val) return toast('Enter a phone number', 'er');
        DB.settings.waNumber = val;
        document.getElementById('s-wa').value = val;
        toast('WhatsApp number saved!', 'ok');
        document.getElementById('waConnBadge').className = 'wa-conn-badge wa-conn-ok';
        document.getElementById('waConnBadge').textContent = '● Connected';
    }

    function testWaConnection() {
        const num = DB.settings?.waNumber || '';
        if (!num) return toast('Save a WhatsApp number first', 'er');
        const msg = encodeURIComponent(`Hello! This is a test message from ${DB.settings?.name || 'OPTMS Tech Library'} ERP. ✅`);
        window.open(`https://wa.me/${num}?text=${msg}`, '_blank');
        waSessionMsgCount++;
        document.getElementById('waConnMsgCount').textContent = waSessionMsgCount + ' messages this session';
        toast('WhatsApp test opened!', 'wa');
    }


    // ═══ SEATS (with fee status highlight) ═══
    // ── SEAT MAP STATE ──
    let seatActiveBatch=null, seatSelectedCell=null;

    // ── Multi-shift detection ──────────────────────────────────────────────
    function buildMultiShiftMap(){
        const nameMap={};
        DB.students.forEach(s=>{
            const key=`${s.fname}|${s.lname}`.toLowerCase().trim();
            if(!nameMap[key])nameMap[key]=[];
            nameMap[key].push(s);
        });
        DB.students.forEach(s=>{
            const key=`${s.fname}|${s.lname}`.toLowerCase().trim();
            s.otherShifts=(nameMap[key]||[]).filter(x=>x.id!==s.id);
        });
    }

    function batchIcon(name){
        const n=(name||'').toLowerCase();
        if(n.includes('1st')||n.includes('early')||n.includes('morning')) return 'wb_twilight';
        if(n.includes('2nd')||n.includes('afternoon'))                      return 'wb_sunny';
        if(n.includes('3rd')||n.includes('evening'))                        return 'bedtime';
        if(n.includes('night'))                                              return 'nights_stay';
        return 'schedule';
    }

    function renderSeats(){
        buildMultiShiftMap();
        const total=DB.batches.reduce((a,b)=>a+b.total,0);
        const occ=DB.batches.reduce((a,b)=>a+b.occupied,0);
        const vac=total-occ;
        document.getElementById('st-total').textContent=total;
        document.getElementById('st-vacant').textContent=vac;
        document.getElementById('st-occupied').textContent=occ;
        document.getElementById('st-batches').textContent=`Across ${DB.batches.length} batch${DB.batches.length!==1?'es':''}`;
        document.getElementById('st-vacant-pct').textContent=total?`${Math.round(vac/total*100)}% available`:'';
        document.getElementById('st-occ-pct').textContent=total?`${Math.round(occ/total*100)}% occupancy`:'';

        // Default to first batch if none selected (or selected one got deleted)
        if(!seatActiveBatch||!DB.batches.find(b=>b.id===seatActiveBatch)){
            seatActiveBatch=DB.batches[0]?.id||null;
        }

        // ── Render tab bar ──
        document.getElementById('seatBatchTabs').innerHTML=DB.batches.map(b=>{
            const pct=b.total>0?Math.round(b.occupied/b.total*100):0;
            const dueCount=DB.students.filter(s=>s.batchId===b.id&&(s.feeStatus==='pending'||s.feeStatus==='partial'||s.feeStatus==='overdue')).length;
            return`<button class="shift-tab${b.id===seatActiveBatch?' active':''}" onclick="switchSeatBatch('${b.id}')">
                <span class="mi fill">${batchIcon(b.name)}</span>
                ${b.name}
                <span class="shift-tab-badge">${b.occupied}/${b.total}</span>
                ${dueCount>0?`<span class="shift-tab-badge" style="background:var(--ro);color:#fff">${dueCount}</span>`:''}
            </button>`;
        }).join('')||'';

        renderActiveBatchSeats();
    }

    function switchSeatBatch(bId){
        seatActiveBatch=bId;
        seatSelectedCell=null;
        renderSeats();
        seatDetailEmpty();
    }

    function renderActiveBatchSeats(){
        const grid=document.getElementById('seatBatchGrid');
        const b=DB.batches.find(x=>x.id===seatActiveBatch);
        if(!b){grid.innerHTML='<div style="text-align:center;padding:40px;color:var(--tx3)">No batches yet. Click + Add Batch to get started.</div>';return;}

        const bi=DB.batches.findIndex(x=>x.id===b.id);
        const pct=b.total>0?Math.round(b.occupied/b.total*100):0;
        const barCls=pct>=100?'sf-r':pct>=70?'sf-y':'sf-g';
        const stLbl=pct>=100?'Full':pct>=70?'Filling':'Open';
        const stColor=pct>=100?'var(--ro)':pct>=70?'var(--gd)':'var(--em)';
        const stBg=pct>=100?'var(--c-rose)':pct>=70?'var(--c-amber)':'var(--c-green)';
        const stBr=pct>=100?'var(--cr)':pct>=70?'var(--ca2)':'var(--cg)';

        const bStudents=DB.students.filter(s=>s.batchId===b.id);
        const map={};bStudents.forEach(s=>{if(s.seat)map[s.seat]=s;});
        let cntVac=0,cntPaid=0,cntDue=0,cntOD=0,cells='';

        for(let i=1;i<=b.total;i++){
            const sn=seatLbl(b.name,i);
            const stu=map[sn];
            let cls='seat-vac',ttText=`${sn} — Vacant`,inner='',statusIc='';
            if(stu){
                const init=(stu.fname[0]+(stu.lname?stu.lname[0]:'')).toUpperCase();
                if(stu.feeStatus==='overdue'){
                    cls='seat-overdue';cntOD++;statusIc='warning';
                    ttText=`${sn} · ${stu.fname} ${stu.lname||''} — Overdue ₹${stu.netFee-stu.paidAmt}`;
                } else if(stu.feeStatus==='pending'||stu.feeStatus==='partial'){
                    cls='seat-due';cntDue++;statusIc='schedule';
                    ttText=`${sn} · ${stu.fname} ${stu.lname||''} — ${stu.feeStatus==='partial'?'Partial':'Pending'} ₹${stu.netFee-stu.paidAmt} due`;
                } else {
                    cls='seat-occ';cntPaid++;statusIc='person';
                    ttText=`${sn} · ${stu.fname} ${stu.lname||''} — Paid ✓`;
                }
                const multiNote=stu.otherShifts&&stu.otherShifts.length>0?' · 🔀 Multi-shift':'';
                inner=`<div class="seat-num">${sn}</div>
                       <span class="mi fill seat-status-ic">${statusIc}</span>
                       <div class="seat-init">${init}</div>`;
                ttText+=multiNote;
            } else {
                cntVac++;
                inner=`<div class="seat-num">${sn}</div>
                       <span class="mi fill" style="font-size:16px;line-height:1;opacity:.4">chair</span>`;
            }
            const multiDot=stu&&stu.otherShifts&&stu.otherShifts.length>0?'<div class="seat-multishift-dot"></div>':'';
            const isSelected=seatSelectedCell===`${b.id}|${sn}`;
            cells+=`<div class="seat-cell ${cls}${isSelected?' seat-selected':''}" id="sc-${b.id}-${sn}" onclick="onSeatClick('${b.id}','${sn}',this)">
                <div class="seat-tooltip">${ttText}</div>
                ${multiDot}${inner}
            </div>`;
        }

        // Summary chips
        const chips=[
            cntVac>0  ?`<span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;border:1.5px solid var(--br);background:var(--sf2);font-size:11px;font-weight:700;color:var(--tx2)"><span class="mi fill" style="font-size:12px;color:#94a3b8">chair</span>${cntVac} Vacant</span>`:'',
            cntPaid>0 ?`<span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;border:1.5px solid #a5b4fc;background:#eef2ff;font-size:11px;font-weight:700;color:#3730a3"><span class="mi fill" style="font-size:12px">person</span>${cntPaid} Paid</span>`:'',
            cntDue>0  ?`<span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;border:1.5px solid var(--ca2);background:var(--c-amber);font-size:11px;font-weight:700;color:#854d0e"><span class="mi" style="font-size:12px">schedule</span>${cntDue} Pending</span>`:'',
            cntOD>0   ?`<span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;border:1.5px solid var(--cr);background:var(--c-rose);font-size:11px;font-weight:700;color:#9f1239;animation:seatPulse 1s infinite"><span class="mi" style="font-size:12px">warning</span>${cntOD} Overdue</span>`:'',
        ].filter(Boolean).join('');

        document.getElementById('seatBatchGrid').innerHTML=`<div style="background:var(--sf);border:1px solid var(--br);border-radius:var(--r);box-shadow:var(--sh);overflow:hidden" id="bc-${b.id}">
            <div style="padding:12px 16px;border-bottom:1px solid var(--br);display:flex;align-items:center;justify-content:space-between;background:var(--sf2)">
                <div style="display:flex;align-items:center;gap:11px">
                    <div style="width:40px;height:40px;border-radius:10px;background:var(--sf);border:1.5px solid var(--br);display:flex;align-items:center;justify-content:center;flex-shrink:0">
                        <span class="mi fill" style="color:var(--ac);font-size:20px">${batchIcon(b.name)}</span>
                    </div>
                    <div>
                        <div style="font-size:13.5px;font-weight:700;color:var(--tx)">${b.name}</div>
                        <div style="font-size:10.5px;color:var(--tx3);font-family:var(--fm);margin-top:2px">${fmtT(b.startTime)} – ${fmtT(b.endTime)} &nbsp;·&nbsp; ₹${b.baseFee}/mo &nbsp;·&nbsp; AC +₹${b.acExtra}</div>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:6px">
                    <span style="padding:3px 10px;border-radius:20px;font-size:9.5px;font-weight:700;font-family:var(--fm);background:${stBg};border:1.5px solid ${stBr};color:${stColor}">${stLbl}</span>
                    <button onclick="editBatch(${bi})" class="btn bg" style="font-size:10.5px;padding:4px 8px"><span class="mi sm">edit</span></button>
                    <button onclick="delBatch(${bi})" class="btn bd" style="font-size:10.5px;padding:4px 8px"><span class="mi sm">close</span></button>
                </div>
            </div>
            <div style="padding:10px 16px 6px">
                <div style="display:flex;justify-content:space-between;margin-bottom:5px">
                    <span style="font-size:11.5px;font-weight:600;color:var(--em);display:flex;align-items:center;gap:4px"><span class="mi fill" style="font-size:13px">chair</span>${b.total-b.occupied} Vacant</span>
                    <span style="font-size:11.5px;font-weight:600;color:var(--ac);display:flex;align-items:center;gap:4px"><span class="mi fill" style="font-size:13px">person</span>${b.occupied} Occupied</span>
                    <span style="font-size:11.5px;color:var(--tx3)">${b.total} Total</span>
                </div>
                <div class="sbar"><div class="sfill ${barCls}" style="width:${pct}%"></div></div>
            </div>
            <div style="padding:10px 16px 14px">
                <div class="seat-visual">${cells}</div>
                ${chips?`<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:12px;padding-top:12px;border-top:1px solid var(--br)">${chips}</div>`:''}
            </div>
        </div>`;
    }

    function onSeatClick(bId,sn,el){
        document.querySelectorAll('.seat-cell').forEach(c=>c.classList.remove('seat-selected'));
        el.classList.add('seat-selected');
        seatSelectedCell=`${bId}|${sn}`;
        const b=DB.batches.find(x=>x.id===bId);
        if(!b)return;
        const bStudents=DB.students.filter(x=>x.batchId===bId);
        const map={};bStudents.forEach(s=>{if(s.seat)map[s.seat]=s;});
        renderSeatDetail(b,sn,map[sn]);
    }

    function jumpToBatch(batchId,seatNum,stuId){
        // Switch to the target shift's tab
        seatActiveBatch=batchId;
        seatSelectedCell=null;
        renderSeats();
        // Select the seat and flash-highlight it once the grid has rendered
        setTimeout(()=>{
            const cell=document.getElementById(`sc-${batchId}-${seatNum}`);
            if(cell){
                cell.click();
                cell.style.boxShadow='0 0 0 4px rgba(249,115,22,.4)';
                setTimeout(()=>{cell.style.boxShadow='';},1500);
            }
        },50);
    }

    function seatDetailEmpty(){
        seatSelectedCell=null;
        document.querySelectorAll('.seat-cell').forEach(c=>c.classList.remove('seat-selected'));
        document.getElementById('seatDetailPanel').innerHTML=`
        <div style="padding:40px 20px;text-align:center">
            <span class="mi fill" style="font-size:46px;color:var(--br);display:block;margin-bottom:10px">chair</span>
            <div style="font-size:12.5px;color:var(--tx2);font-weight:500">Click any seat to view details</div>
            <div style="font-size:11px;color:var(--tx3);margin-top:6px;line-height:1.6">Vacant → assign a student<br/>Occupied → full profile &amp; actions</div>
        </div>`;
    }

    function renderSeatDetail(b,sn,stu){
        const panel=document.getElementById('seatDetailPanel');
        if(!stu){
            panel.innerHTML=`
            <div style="padding:16px;display:flex;flex-direction:column;gap:12px">
                <div style="display:flex;align-items:flex-start;justify-content:space-between">
                    <div>
                        <div style="font-size:30px;font-weight:700;color:var(--tx);font-family:var(--fd);line-height:1">${sn}</div>
                        <div style="font-size:11px;color:var(--tx3);margin-top:3px;font-family:var(--fm)">${b.name} · ${fmtT(b.startTime)}–${fmtT(b.endTime)}</div>
                    </div>
                    <span style="display:inline-flex;align-items:center;gap:5px;background:var(--sf2);border:1.5px solid var(--br);border-radius:20px;padding:4px 10px;font-size:10px;font-weight:700;color:var(--tx3)">
                        <span class="mi fill" style="font-size:13px">chair</span> Vacant
                    </span>
                </div>
                <div style="background:var(--c-green);border:1px solid var(--cg);border-radius:var(--r2);padding:10px 13px;font-size:12px;color:#166534;font-weight:500;display:flex;align-items:center;gap:7px">
                    <span class="mi fill" style="font-size:17px">chair</span> This seat is free and ready to assign.
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:3px">Batch</div><div style="font-size:12px;font-weight:600;color:var(--tx)">${b.name}</div></div>
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:3px">Monthly Fee</div><div style="font-size:12px;font-weight:600;color:var(--tx)">₹${b.baseFee}</div></div>
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:3px">Time</div><div style="font-size:12px;font-weight:600;color:var(--tx)">${fmtT(b.startTime)} – ${fmtT(b.endTime)}</div></div>
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:3px">AC Extra</div><div style="font-size:12px;font-weight:600;color:var(--tx)">₹${b.acExtra}</div></div>
                </div>
                <button class="btn bp" style="width:100%;justify-content:center;padding:10px" onclick="openAllocSeatPrefilled('${b.id}','${sn}')">
                    <span class="mi sm">person_add</span> Assign Student Here
                </button>
            </div>`;
            return;
        }

        // Occupied seat
        const initials=(stu.fname[0]+(stu.lname?stu.lname[0]:'')).toUpperCase();
        const balance=stu.netFee-stu.paidAmt;
        const stMap={
            paid:   {lbl:'Paid',    ic:'check_circle', color:'#3730a3', bg:'#eef2ff', br:'#a5b4fc'},
            pending:{lbl:'Pending', ic:'schedule',     color:'#92400e', bg:'var(--c-amber)', br:'var(--ca2)'},
            partial:{lbl:'Partial', ic:'timelapse',    color:'#075985', bg:'var(--c-sky)', br:'var(--cs)'},
            overdue:{lbl:'Overdue', ic:'warning',      color:'#9f1239', bg:'var(--c-rose)', br:'var(--cr)'},
        };
        const st=stMap[stu.feeStatus]||stMap.pending;
        const admDate=fmtDate(stu.joinDate)||'—';
        const expDate=fmtDate(stu.dueDate)||'—';
        const isExpiring=stu.feeStatus==='overdue';

        // Multi-shift banner — students enrolled in more than one batch (matched by fname+lname)
        const sameNameOthers=DB.students.filter(s=>s.id!==stu.id&&s.fname===stu.fname&&(s.lname||'')===(stu.lname||''));
        const multiHTML=sameNameOthers.length>0?`
        <div style="border-radius:var(--r2);border:1.5px solid #fed7aa;background:#fff7ed;padding:11px 13px">
            <div style="display:flex;align-items:center;gap:7px;margin-bottom:8px">
                <span class="mi" style="font-size:15px;color:#f97316">swap_horiz</span>
                <span style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:#9a3412;font-family:var(--fm)">Multi-Shift Student</span>
                <span style="margin-left:auto;padding:2px 8px;border-radius:20px;background:#ffedd5;border:1px solid #fed7aa;font-size:9.5px;font-weight:700;color:#9a3412;font-family:var(--fm)">${sameNameOthers.length+1} shifts</span>
            </div>
            <div style="font-size:11px;color:#c2410c;margin-bottom:7px">Also enrolled in:</div>
            <div style="display:flex;flex-direction:column;gap:5px">
                ${sameNameOthers.map(os=>{
                    const ob=DB.batches.find(x=>x.id===os.batchId);
                    const osFeeColor=os.feeStatus==='paid'?'var(--em)':os.feeStatus==='overdue'?'var(--ro)':'#92400e';
                    return`<div style="display:flex;align-items:center;justify-content:space-between;background:#fff;border-radius:var(--r2);border:1px solid #fed7aa;padding:7px 10px">
                        <div style="display:flex;align-items:center;gap:7px">
                            <span class="mi fill" style="font-size:16px;color:var(--ac)">schedule</span>
                            <div>
                                <div style="font-size:11.5px;font-weight:600;color:var(--tx)">${ob?ob.name:os.batchId}</div>
                                <div style="font-size:10px;color:var(--tx3)">Seat ${os.seat||'—'} · <span style="color:${osFeeColor};font-weight:600">${os.feeStatus}</span>${os.feeStatus!=='paid'?` · ₹${os.netFee-os.paidAmt} due`:''}</div>
                            </div>
                        </div>
                        <button class="btn bg" style="font-size:10px;padding:4px 8px;color:#9a3412;border-color:#fed7aa" onclick="jumpToBatch('${os.batchId}','${os.seat}','${os.id}')">
                            <span class="mi sm">arrow_forward</span>
                        </button>
                    </div>`;
                }).join('')}
            </div>
        </div>`:'';

        panel.innerHTML=`
        <div style="padding:16px;display:flex;flex-direction:column;gap:12px">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px">
                <div>
                    <div style="font-size:30px;font-weight:700;color:var(--tx);font-family:var(--fd);line-height:1">${sn}</div>
                    <div style="font-size:11px;color:var(--tx3);margin-top:3px;font-family:var(--fm)">${b.name} · ${fmtT(b.startTime)}–${fmtT(b.endTime)}</div>
                </div>
                <span style="display:inline-flex;align-items:center;gap:5px;background:${st.bg};border:1.5px solid ${st.br};border-radius:20px;padding:4px 10px;font-size:10px;font-weight:700;color:${st.color};white-space:nowrap">
                    <span class="mi fill" style="font-size:13px">${st.ic}</span>${st.lbl}
                </span>
            </div>

            <!-- Student Card -->
            <div style="background:var(--sf2);border-radius:var(--r2);padding:12px;border:1px solid var(--br)">
                <div style="display:flex;align-items:center;gap:11px;margin-bottom:11px">
                    <div style="width:44px;height:44px;border-radius:50%;background:${stu.color||'var(--ac)'};display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:700;color:#fff;flex-shrink:0;box-shadow:0 2px 8px rgba(0,0,0,.15)">${initials}</div>
                    <div>
                        <div style="font-size:13.5px;font-weight:700;color:var(--tx)">${stu.fname} ${stu.lname||''}</div>
                        <div style="font-size:10.5px;color:var(--tx3);font-family:var(--fm)">${stu.id}</div>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:9px">
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:2px">Net Fee</div><div style="font-size:12.5px;font-weight:600;color:var(--tx)">₹${stu.netFee}</div></div>
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:2px">Paid</div><div style="font-size:12.5px;font-weight:600;color:var(--tx)">₹${stu.paidAmt}</div></div>
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:2px">Balance</div><div style="font-size:12.5px;font-weight:600;color:${balance>0?'var(--ro)':'var(--em)'}">₹${balance}</div></div>
                    <div><div style="font-size:9.5px;color:var(--tx3);text-transform:uppercase;letter-spacing:.7px;font-family:var(--fm);font-weight:600;margin-bottom:2px">Seat Type</div><div style="font-size:12px;font-weight:600;color:var(--tx)">${stu.seatType==='ac'?'❄ AC':'Standard'}</div></div>
                </div>
            </div>

            ${multiHTML}

            <!-- Dates -->
            <div style="border:1px solid var(--br);border-radius:var(--r2);overflow:hidden">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:9px 13px;border-bottom:1px solid var(--br)">
                    <div style="display:flex;align-items:center;gap:7px;font-size:12px;color:var(--tx2)"><span class="mi sm" style="color:var(--tx3)">calendar_today</span>Admission Date</div>
                    <div style="font-size:11.5px;font-weight:700;color:var(--tx);font-family:var(--fm)">${admDate}</div>
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;padding:9px 13px;${isExpiring?'background:var(--c-rose)':''}">
                    <div style="display:flex;align-items:center;gap:7px;font-size:12px;color:${isExpiring?'var(--ro)':'var(--tx2)'}"><span class="mi sm" style="color:${isExpiring?'var(--ro)':'var(--tx3)'}">timer</span>Expiry Date</div>
                    <div style="font-size:11.5px;font-weight:700;color:${isExpiring?'var(--ro)':'var(--tx)'};font-family:var(--fm)">${expDate}</div>
                </div>
            </div>

            ${balance>0?`<div style="background:${stu.feeStatus==='overdue'?'var(--c-rose)':'var(--c-amber)'};border:1px solid ${stu.feeStatus==='overdue'?'var(--cr)':'var(--ca2)'};border-radius:var(--r2);padding:9px 13px;display:flex;justify-content:space-between;align-items:center">
                <span style="font-size:11.5px;font-weight:600;color:${stu.feeStatus==='overdue'?'#9f1239':'#92400e'}">Balance Due</span>
                <span style="font-size:13.5px;font-weight:800;color:${stu.feeStatus==='overdue'?'var(--ro)':'var(--gd)'}">₹${balance}</span>
            </div>`:''}

            <!-- Action buttons -->
            <div style="display:flex;flex-direction:column;gap:7px">
                <button class="btn bp" style="width:100%;justify-content:center;padding:9px" onclick="openAllocSeatPrefilled('${b.id}','${sn}')">
                    <span class="mi sm">swap_horiz</span> Change Seat
                </button>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:7px">
                    <button class="btn bg" style="justify-content:center;padding:8px" onclick="openStudentProfile('${stu.id}')">
                        <span class="mi sm">person</span> Profile
                    </button>
                    <button class="btn bg" style="justify-content:center;padding:8px;color:var(--ac);border-color:var(--ac)" onclick="openStudentProfile('${stu.id}')">
                        <span class="mi sm">autorenew</span> Renew
                    </button>
                </div>
                <button class="btn bd" style="width:100%;justify-content:center;padding:8px" onclick="if(confirm('Release seat ${sn} from ${stu.fname}?'))deallocSeat('${stu.id}')">
                    <span class="mi sm">no_accounts</span> Release Seat
                </button>
            </div>
        </div>`;
    }

    async function deallocSeat(stuId){
        const stu=DB.students.find(s=>s.id===stuId);
        if(!stu)return false;
        let res=null;
        try { res = await apiPost('release_seat',{student_id:stuId}); } catch(e) { res = { error: 'network' }; }
        if (res && res.error) { toast('Could not release the seat on the server. Please try again.','er'); return false; }
        const _relSeat=stu.seat||'', _relName=`${stu.fname} ${stu.lname}`;
        const b=DB.batches.find(x=>x.id===stu.batchId);
        if(b&&b.occupied>0)b.occupied--;
        stu.seat='';stu.batchId='';
        toast('Seat released','ok');
        if(_relSeat) auditLog('seat_release', `Released seat <strong>${_relSeat}</strong> from <strong>${_relName}</strong>`);
        delete renHolds[stuId]; apiPost('clear_hold',{student_id:stuId}).catch(()=>{});
        seatSelectedCell=null;
        renderSeats();seatDetailEmpty();
        return true;
    }

    function seatLbl(n,i){const p={'Early Morning':'E','Morning':'A','Afternoon':'B','Evening':'C','Night':'D','Late Night':'F'};return`${p[n]||'X'}-${String(i).padStart(2,'0')}`;}

    function populateAllocSeats(prefillSeat) {
        const bId = gv('as-bt');
        const stuId = gv('as-stu');
        const sel = document.getElementById('as-st');
        if (!bId) { sel.innerHTML = '<option value="">-- Select Batch First --</option>'; return; }
        const b = DB.batches.find(x => x.id === bId);
        if (!b) { sel.innerHTML = '<option value="">-- Batch not found --</option>'; return; }

        // Seats taken by OTHER students in this batch (exclude current student so their current seat shows as available)
        const takenSeats = new Set(
            DB.students
                .filter(s => s.batchId === bId && s.seat && s.id !== stuId)
                .flatMap(s => {
                    const raw = String(s.seat);
                    return /^\d+$/.test(raw) ? [raw, seatLbl(b.name, +raw)] : [raw];
                })
        );

        const opts = ['<option value="">-- No Preference --</option>'];
        for (let i = 1; i <= b.total; i++) {
            const sn = seatLbl(b.name, i);
            if (!takenSeats.has(sn)) {
                opts.push(`<option value="${sn}">${sn}</option>`);
            }
        }
        if (opts.length === 1) opts.push('<option disabled>⚠ No vacant seats in this batch</option>');
        sel.innerHTML = opts.join('');

        // Prefill the current seat if provided (student's existing seat)
        if (prefillSeat) sel.value = prefillSeat;
    }

    function editBatch(idx){
        editBatchIdx=idx;const b=DB.batches[idx];
        document.getElementById('mAddBatchTitle').textContent='✏ Edit Batch';
        document.getElementById('batchSaveBtn').textContent='Save Changes';
        document.getElementById('ab-nm').value=b.name;document.getElementById('ab-st').value=b.startTime;
        document.getElementById('ab-et').value=b.endTime;document.getElementById('ab-ts').value=b.total;
        document.getElementById('ab-fe').value=b.baseFee;document.getElementById('ab-ac').value=b.acExtra;
        openM('mAddBatch');
    }
    function saveBatch(){
        const nm=gv('ab-nm'),st=gv('ab-st'),et=gv('ab-et'),ts=+gv('ab-ts'),fe=+gv('ab-fe'),ac=+gv('ab-ac');
        if(!nm||!st||!et||!ts||!fe)return toast('Fill required fields','er');
        if(editBatchIdx>=0){
            const b=DB.batches[editBatchIdx];
            if(ts<b.occupied)return toast('Cannot reduce below occupied','er');
            Object.assign(b,{name:nm,startTime:st,endTime:et,total:ts,baseFee:fe,acExtra:ac});
            toast(`"${nm}" updated!`,'ok');editBatchIdx=-1;
        } else {
            DB.batches.push({id:'BT-'+Date.now(),name:nm,startTime:st,endTime:et,total:ts,occupied:0,baseFee:fe,acExtra:ac});
            addActivity('🆕','rgba(74,124,111,.14)',`Batch "<strong>${nm}</strong>" added (${ts} seats)`);
            toast(`Batch "${nm}" created!`,'ok');
        }
        closeM('mAddBatch');document.getElementById('mAddBatchTitle').textContent='Add New Batch';document.getElementById('batchSaveBtn').textContent='Add Batch';editBatchIdx=-1;
        renderSeats();populateBatchSelects();
    }
    function delBatch(idx){if(!confirm('Delete batch?'))return;DB.batches.splice(idx,1);toast('Deleted','wn');renderSeats();populateBatchSelects();}
    function populateBatchSelects(){
        const opts=DB.batches.map(b=>`<option value="${b.id}">${b.name} (${fmtT(b.startTime)}–${fmtT(b.endTime)})</option>`).join('');
        ['en-bt','as-bt','attBatchF'].forEach(id=>{const el=document.getElementById(id);if(!el)return;if(id==='attBatchF')el.innerHTML=`<option value="all">All Batches</option>`+opts;else el.innerHTML=`<option value="">-- Select --</option>`+opts;});
    }
    function fmtT(t){const[h,m]=t.split(':');const hr=+h;return`${hr===0?12:hr>12?hr-12:hr}:${m} ${hr<12?'AM':'PM'}`;}

    // ═══ ENROLL ═══

    function calcEnrollDueDate() {
        const joinVal = document.getElementById('en-dt').value;
        const months  = +document.getElementById('en-dur').value || 1;
        const base    = joinVal ? new Date(joinVal) : new Date();
        base.setMonth(base.getMonth() + months);
        document.getElementById('en-due').value = base.toISOString().split('T')[0];

        // If a batch is already selected, refresh the fee note (shows multi-month total)
        const baseFee = +(document.getElementById('en-fe').value) || 0;
        if (baseFee > 0) {
            applyEnrollDiscount(baseFee);
            return; // applyEnrollDiscount calls calcEnrollDueDate again internally but won't loop
        }

        // No batch selected yet — nothing to show
        const feeNote = document.getElementById('en-fee-note');
        if (feeNote) feeNote.style.display = 'none';
    }


   //     const bId=gv('en-bt'),acType=gv('en-ac');const b=DB.batches.find(x=>x.id===bId);
   //     if(!b){document.getElementById('en-fe').value='';document.getElementById('en-net-fe').value='';document.getElementById('en-fee-note').style.display='none';return;}
   //     const base=b.baseFee+(acType==='ac'?b.acExtra:0);
   //     document.getElementById('en-fe').value=base;
   //     applyEnrollDiscount(base);
   // }

   function calcEnrollFee(){
    const bId = gv('en-bt'), acType = gv('en-ac');
    const b = DB.batches.find(x => x.id === bId);

    // ── Fee calculation (unchanged) ──
    if(!b){
        document.getElementById('en-fe').value = '';
        document.getElementById('en-net-fe').value = '';
        document.getElementById('en-fee-note').style.display = 'none';

        // Reset seat dropdown
        document.getElementById('en-st').innerHTML = '<option value="">-- Select Batch First --</option>';
        return;
    }

    const base = b.baseFee + (acType === 'ac' ? b.acExtra : 0);
    document.getElementById('en-fe').value = base;
    applyEnrollDiscount(base);

    // ── Populate vacant seats for selected batch ──
    const takenSeats = new Set(
        DB.students
            .filter(s => s.batchId === bId && s.seat)
            .flatMap(s => {
                const raw = String(s.seat);
                return /^\d+$/.test(raw) ? [raw, seatLbl(b.name, +raw)] : [raw];
            })
    );

    const totalSeats = b.total;
    const opts = ['<option value="">-- No Preference --</option>'];

    for (let i = 1; i <= totalSeats; i++) {
        const sn = seatLbl(b.name, i);
        if (!takenSeats.has(sn)) {
            const label = acType === 'ac' ? `${sn} ❄` : sn;
            opts.push(`<option value="${sn}">${label}</option>`);
        }
    }

    if (opts.length === 1) {
        opts.push('<option disabled>⚠ No vacant seats in this batch</option>');
    }

    document.getElementById('en-st').innerHTML = opts.join('');
}


    function applyEnrollDiscount(base){
        if(!base)base=+gv('en-fe');
        const dtype=gv('en-disc-type'),dval=+gv('en-disc-val')||0;
        let disc=0;
        if(dtype==='flat')disc=Math.min(dval,base);
        else if(dtype==='percent')disc=Math.round(base*dval/100);
        const net=base-disc;
        document.getElementById('en-net-fe').value=net;

        // Recalculate due date directly (no recursive call)
        const joinVal = document.getElementById('en-dt').value;
        const months  = +document.getElementById('en-dur').value || 1;
        const baseDate = joinVal ? new Date(joinVal) : new Date();
        baseDate.setMonth(baseDate.getMonth() + months);
        document.getElementById('en-due').value = baseDate.toISOString().split('T')[0];

        const note=document.getElementById('en-fee-note');
        note.style.display='block';
        const discPart = disc>0
            ? ` <span style="color:var(--or)">− Discount: ₹${disc}</span> = <strong style="color:var(--em)">₹${net}/month</strong>`
            : ` = ₹${net}/month`;
        if(months > 1){
            note.innerHTML=`💡 Base: ₹${base}${discPart} &nbsp;|&nbsp; 📅 <strong>${months} months</strong> × ₹${net}/mo = <strong style="color:var(--ac)">₹${(net*months).toLocaleString('en-IN')} total</strong>`;
        } else {
            note.innerHTML=`💡 Base: ₹${base}${discPart} · Due: <strong>${baseDate.toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'})}</strong>`;
        }
    }
    document.getElementById('en-bt').addEventListener('change',calcEnrollFee);
    document.getElementById('en-ac').addEventListener('change',calcEnrollFee);
    document.getElementById('en-disc-type').addEventListener('change',()=>applyEnrollDiscount(+gv('en-fe')));
    document.getElementById('en-disc-val').addEventListener('input',()=>applyEnrollDiscount(+gv('en-fe')));
    // Set today as default join date and calculate initial due date
    const enDtEl = document.getElementById('en-dt');
    if (enDtEl && !enDtEl.value) { enDtEl.value = new Date().toISOString().split('T')[0]; calcEnrollDueDate(); }

    function enrollStudent(){
        const fn=gv('en-fn'),ln=gv('en-ln'),ph=gv('en-ph'),bt=gv('en-bt'),fe=+gv('en-fe'),net=+gv('en-net-fe'),ac=gv('en-ac');
        if(!fn||!ln||!ph||!bt||!fe)return toast('Fill required fields','er');
        const batch=DB.batches.find(b=>b.id===bt);
        if(batch&&batch.occupied>=batch.total)return toast(`${batch.name} is full!`,'er');
        const id='STU-'+String(DB.students.length+1).padStart(3,'0');
        const cols=['#3d6ff0','#d97706','#0284c7','#7c3aed','#dc2626','#16a34a'];
        const due=new Date();due.setDate(due.getDate()+11);
        const discType=gv('en-disc-type'),discVal=+gv('en-disc-val')||0,discReason=gv('en-disc-reason');
        DB.students.push({id,fname:fn,lname:ln,phone:ph,email:gv('en-em'),batchId:bt,seatType:ac,seat:gv('en-st'),baseFee:fe,discount:{type:discType,value:discVal,reason:discReason},netFee:net||fe,paidAmt:0,feeStatus:'pending',paidOn:'-',dueDate:due.toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}),course:gv('en-co'),addr:gv('en-ad'),color:cols[DB.students.length%cols.length],joinDate:new Date().toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'})});
        if(batch)batch.occupied++;DB.attendance[id]='present';
        addActivity('<span class="mi lg" style="color:#1e40af">school</span>','rgba(58,125,94,.14)',`<strong>${fn} ${ln}</strong> enrolled in ${batch?.name||bt}${fe>net?` (₹${fe-net} discount)`:''}`);
        addNotif('success','New Enrollment',`${fn} ${ln} enrolled`);
        if(document.getElementById('en-wa').checked)setTimeout(()=>waQuick(id,'welcome'),600);
        closeM('mEnroll');toast(`${fn} ${ln} enrolled${fe>net?` with ₹${fe-net} discount`:''}!`,'ok');
        ['en-fn','en-ln','en-ph','en-em','en-bt','en-fe','en-net-fe','en-st','en-co','en-ad','en-disc-val','en-disc-reason'].forEach(i=>{const el=document.getElementById(i);if(el)el.value='';});
        document.getElementById('en-fee-note').style.display='none';
        refreshAll();updateBadges();
    }

    // ═══ ATTENDANCE ═══
    // Stores today's biometric check-in/out per student_id
    const _bioToday = {};
    let attPage=1, attPerPage=10;

    function renderAtt(){
        const today=new Date().toLocaleDateString('en-IN',{weekday:'long',year:'numeric',month:'long',day:'numeric'});
        document.getElementById('attLbl').textContent=`Date: ${today}`;
        const bf=gv('attBatchF');
        const list=DB.students.filter(s=>bf==='all'||s.batchId===bf);
        const prs=list.filter(s=>DB.attendance[s.id]==='present').length;
        document.getElementById('at-p').textContent=prs;
        document.getElementById('at-a').textContent=list.length-prs;
        document.getElementById('at-r').textContent=list.length?Math.round(prs/list.length*100)+'%':'0%';
        document.getElementById('at-t').textContent=list.length;
        const attTotal=list.length, attPages=Math.ceil(attTotal/attPerPage)||1;
        attPage=Math.min(attPage,attPages);
        const attSl=list.slice((attPage-1)*attPerPage,attPage*attPerPage);
        document.getElementById('attTable').innerHTML=attSl.map(s=>{
            const st=DB.attendance[s.id]||'absent';
            const bio=_bioToday[s.id]||{};
            const checkIn=bio.in||'—';
            const checkOut=bio.out||'—';
            // Calculate hours studied
            let hrs='—';
            if(bio.in && bio.out){
                const [ih,im]=bio.in.split(':').map(Number);
                const [oh,om]=bio.out.split(':').map(Number);
                const mins=(oh*60+om)-(ih*60+im);
                if(mins>0) hrs=Math.floor(mins/60)+'h '+(mins%60)+'m';
            }
            const bioMark=bio.in?`<span style="font-size:9px;background:#dcfce7;border:1px solid #a3e8d4;color:#166534;padding:1px 5px;border-radius:4px;font-weight:700;font-family:var(--fm)">🖐️</span>`:'';
            return `<tr>
            <td><div class="si"><div class="sav" style="background:${s.color}">${(s.fname?.[0]||'')+(s.lname?.[0]||'')}</div><div><div style="font-weight:600;font-size:12.5px">${s.fname} ${s.lname} ${bioMark}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${s.id}</div></div></div></td>
            <td>${bTag(s.batchId)}</td>
            <td><span style="font-family:var(--fm);font-size:11px">${s.seat||'—'}</span></td>
            <td><span class="tag ${s.feeStatus==='paid'?'tpd':s.feeStatus==='partial'?'tpart':s.feeStatus==='pending'?'tpn':'tod'}">${s.feeStatus==='paid'?'✓ Paid':s.feeStatus==='partial'?'◑ Partial':s.feeStatus==='pending'?'⏳ Pending':'🚨 Overdue'}</span></td>
            <td><span style="font-family:var(--fm);font-size:11px;font-weight:700;color:${bio.in?'var(--em)':'var(--tx3)'}">${checkIn}</span></td>
            <td><span style="font-family:var(--fm);font-size:11px;font-weight:700;color:${bio.out?'var(--ro)':'var(--tx3)'}">${checkOut}</span></td>
            <td><span style="font-family:var(--fm);font-size:11px;font-weight:700;color:var(--ac)">${hrs}</span></td>
            <td><span class="tag ${st==='present'?'tpd':'tod'}">${st==='present'?'✓ Present':'✗ Absent'}</span></td>
            <td><button class="btn ${st==='present'?'bd':'bp'}" style="font-size:10.5px;padding:4px 10px" onclick="togAtt('${s.id}')">${st==='present'?'Absent':'Present'}</button></td>
            </tr>`;
        }).join('')||'<tr><td colspan="9"><div class="empty"><div class="ei">📋</div><div class="et">No students</div></div></td></tr>';
        document.getElementById('attPagI').textContent=`${attSl.length} of ${attTotal}`;
        let attPb='';for(let i=1;i<=attPages;i++) attPb+=`<div class="pb2 ${i===attPage?'active':''}" onclick="attPage=${i};renderAtt()">${i}</div>`;
        document.getElementById('attPagB').innerHTML=attPb;
        // Load QR feed (biometric loaded separately by loadAttBiometric)
        loadQRScans();
    }
    function togAtt(id){DB.attendance[id]=DB.attendance[id]==='present'?'absent':'present';renderAtt();}
    function markAll(p){DB.students.forEach(s=>{DB.attendance[s.id]=p?'present':'absent';});renderAtt();toast(p?'All present':'All absent',p?'ok':'wn');}

    // ═══ BOOKS ═══
    let bkPage=1,bkSearch='',bkPerPage=10;
    function renderBooks(){
        const cf=document.getElementById('bkCatF')?.value||'all';
        let list=DB.books.filter(b=>(cf==='all'||b.category===cf)&&(!bkSearch||`${b.title} ${b.author}`.toLowerCase().includes(bkSearch.toLowerCase())));
        document.getElementById('bkCount').textContent=`${list.length} books`;
        const total=list.length,pages=Math.ceil(total/bkPerPage)||1;
        bkPage=Math.min(bkPage,pages);const sl=list.slice((bkPage-1)*bkPerPage,bkPage*bkPerPage);
        document.getElementById('bkTable').innerHTML=sl.map(b=>{const av=b.available>0;
            return `<tr><td><div style="display:flex;align-items:center;gap:7px"><span style="font-size:17px">${b.emoji}</span><div><div style="font-weight:600;font-size:12.5px">${b.title}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${b.id}</div></div></div></td>
    <td>${b.author}</td><td><span class="tag tac" style="font-size:9px">${b.category}</span></td>
    <td style="font-family:var(--fm);font-weight:700">${b.copies}</td>
    <td><span style="font-family:var(--fm);font-weight:700;color:${av?'var(--em)':'var(--ro)'}">${b.available}</span></td>
    <td><span style="font-family:var(--fm);font-size:11px">${b.shelf||'—'}</span></td>
    <td><span class="tag ${av?'tav':'tis'}">${av?'Available':'Issued'}</span></td>
    <td><div style="display:flex;gap:4px"><button class="btn bp" style="font-size:10px;padding:3px 7px" onclick="openIssueFor('${b.id}')">Issue</button><button class="btn bd" style="font-size:10px;padding:3px 6px" onclick="delBook('${b.id}')"><span class="mi sm">close</span></button></div></td></tr>`;
        }).join('')||'<tr><td colspan="8"><div class="empty"><div class="ei">📚</div><div class="et">No books</div></div></td></tr>';
        document.getElementById('bkPagI').textContent=`${sl.length} of ${total}`;
        let pb='';for(let i=1;i<=pages;i++) pb+=`<div class="pb2 ${i===bkPage?'active':''}" onclick="bkPage=${i};renderBooks()">${i}</div>`;
        document.getElementById('bkPagB').innerHTML=pb;
    }
    function bkSrch(v){bkSearch=v;bkPage=1;renderBooks();}
    function openIssueFor(bkId){populateIssueModal(bkId);openM('mIssueBook');}
    function delBook(id){if(!confirm('Remove?'))return;DB.books=DB.books.filter(b=>b.id!==id);toast('Removed','wn');renderBooks();}
    function addBook(){
        const tl=gv('bk-tl'),au=gv('bk-au'),cp=+gv('bk-cp');if(!tl||!au||!cp)return toast('Fill required','er');
        const emjs=['📘','📙','📗','📕','📔','📒'];
        DB.books.push({id:'BK-'+String(DB.books.length+1).padStart(3,'0'),title:tl,author:au,isbn:gv('bk-is')||'N/A',category:gv('bk-ca'),copies:cp,available:cp,shelf:gv('bk-sh')||'TBD',emoji:emjs[DB.books.length%emjs.length]});
        addActivity('📚','rgba(58,122,176,.14)',`Book "<strong>${tl}</strong>" added`);
        closeM('mAddBook');toast(`Added!`,'ok');renderBooks();
    }

    // ═══ TRANSACTIONS ═══
    let txPage=1, txPerPage=10;
    function renderTx(){
        const iss=DB.transactions.filter(t=>t.status!=='returned');const od=DB.transactions.filter(t=>t.status==='overdue');const rt=DB.transactions.filter(t=>t.status==='returned');const fine=DB.transactions.reduce((a,t)=>a+(t.fine||0),0);
        document.getElementById('tx-is').textContent=iss.length;document.getElementById('tx-od').textContent=od.length;document.getElementById('tx-rt').textContent=rt.length;document.getElementById('tx-fn').textContent=fmt(fine);
        document.getElementById('b-overdue').textContent=od.length;document.getElementById('txCount').textContent=`${DB.transactions.length} transactions`;
        const txTotal=DB.transactions.length, txPages=Math.ceil(txTotal/txPerPage)||1;
        txPage=Math.min(txPage,txPages);
        const txSl=DB.transactions.slice((txPage-1)*txPerPage,txPage*txPerPage);
        document.getElementById('txTable').innerHTML=txSl.map(t=>{
            const s=DB.students.find(x=>x.id===t.studentId);const b=DB.books.find(x=>x.id===t.bookId);if(!s||!b)return'';
            return `<tr><td><div class="si"><div class="sav" style="background:${s.color}">${(s.fname?.[0]||'')+(s.lname?.[0]||'')}</div><span style="font-size:12.5px;font-weight:600">${s.fname} ${s.lname}</span></div></td>
    <td>${b.emoji} ${b.title}</td>
    <td><span style="font-family:var(--fm);font-size:10.5px">${fmtDate(t.issueDate)}</span></td>
    <td><span style="font-family:var(--fm);font-size:10.5px;color:${t.status==='overdue'?'var(--ro)':'inherit'}">${fmtDate(t.dueDate)}</span></td>
    <td><span style="font-family:var(--fm);font-size:10.5px">${t.returnDate||'—'}</span></td>
    <td><span style="font-family:var(--fm);font-weight:700;color:${t.fine>0?'var(--ro)':'inherit'}">₹${t.fine}</span></td>
    <td><span class="tag ${t.status==='returned'?'trt':t.status==='overdue'?'tod':'tis'}">${t.status==='returned'?'✓ Returned':t.status==='overdue'?'⚠ Overdue':'📤 Issued'}</span></td>
    <td>${t.status!=='returned'?`<div style="display:flex;gap:4px"><button class="btn bg" style="font-size:10px;padding:3px 7px" onclick="qReturn('${t.id}')">Return</button><button class="btn bwa" style="font-size:10px;padding:3px 7px" onclick="waQuick('${t.studentId}','book_overdue')"><span class="mi sm">chat</span></button></div>`:''}</td></tr>`;
        }).join('')||'<tr><td colspan="8"><div class="empty"><div class="ei">🔄</div><div class="et">No transactions</div></div></td></tr>';
        document.getElementById('txPagI').textContent=`${txSl.length} of ${txTotal}`;
        let txPb='';for(let i=1;i<=txPages;i++) txPb+=`<div class="pb2 ${i===txPage?'active':''}" onclick="txPage=${i};renderTx()">${i}</div>`;
        document.getElementById('txPagB').innerHTML=txPb;
    }
    function qReturn(txId){populateReturnModal();setTimeout(()=>{document.getElementById('rb-tx').value=txId;calcFine();},50);openM('mReturnBook');}
    function populateIssueModal(bkId){
        document.getElementById('ib-stu').innerHTML='<option value="">-- Select --</option>'+DB.students.map(s=>`<option value="${s.id}">${s.fname} ${s.lname}</option>`).join('');
        document.getElementById('ib-bk').innerHTML='<option value="">-- Select --</option>'+DB.books.filter(b=>b.available>0).map(b=>`<option value="${b.id}" ${b.id===bkId?'selected':''}>${b.emoji} ${b.title} (${b.available})</option>`).join('');
        const today=new Date().toISOString().split('T')[0];document.getElementById('ib-id').value=today;
        const due=new Date();due.setDate(due.getDate()+DB.settings.days);document.getElementById('ib-dd').value=due.toISOString().split('T')[0];
    }
    function issueBook(){
        const stuId=gv('ib-stu'),bkId=gv('ib-bk');if(!stuId||!bkId)return toast('Select student and book','er');
        const bk=DB.books.find(b=>b.id===bkId);const stu=DB.students.find(s=>s.id===stuId);
        if(bk.available<=0)return toast('No copies available!','er');bk.available--;
        const iDate=new Date().toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'});
        const due=new Date();due.setDate(due.getDate()+DB.settings.days);
        DB.transactions.push({id:'TX-'+Date.now(),studentId:stuId,bookId:bkId,issueDate:iDate,dueDate:due.toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}),returnDate:null,fine:0,status:'issued'});
        addActivity('📤','rgba(124,92,191,.14)',`<strong>${stu?.fname}</strong> issued "${bk.title}"`);
        closeM('mIssueBook');toast(`"${bk.title}" issued!`,'ok');refreshAll();updateBadges();
    }
    function populateReturnModal(){
        const active=DB.transactions.filter(t=>t.status!=='returned');
        document.getElementById('rb-tx').innerHTML='<option value="">-- Select --</option>'+active.map(t=>{const s=DB.students.find(x=>x.id===t.studentId);const b=DB.books.find(x=>x.id===t.bookId);return`<option value="${t.id}">${b?.emoji} ${b?.title} → ${s?.fname} (Due:${fmtDate(t.dueDate)})</option>`;}).join('');
        document.getElementById('rb-dt').value=new Date().toISOString().split('T')[0];
    }
    function calcFine(){
        const txId=document.getElementById('rb-tx').value;const tx=DB.transactions.find(t=>t.id===txId);if(!tx)return;
        const due=new Date(tx.dueDate);const today=new Date();
        const diff=Math.max(0,Math.floor((today-due)/(1000*60*60*24)));const fine=diff*DB.settings.fine;
        document.getElementById('rb-fn').value=fine;
        const note=document.getElementById('rb-note');
        if(fine>0){note.style.display='block';note.textContent=`⚠ ${diff} days overdue. Fine: ₹${fine} (₹${DB.settings.fine}/day)`;}else note.style.display='none';
    }
    function returnBook(){
        const txId=gv('rb-tx'),cond=gv('rb-cd');if(!txId)return toast('Select transaction','er');
        const tx=DB.transactions.find(t=>t.id===txId);if(!tx)return;
        const bk=DB.books.find(b=>b.id===tx.bookId);const stu=DB.students.find(s=>s.id===tx.studentId);
        if(cond!=='Lost')bk.available++;
        tx.fine=+gv('rb-fn')||0;tx.status='returned';tx.returnDate=new Date().toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'});
        addActivity('📩','rgba(58,125,94,.14)',`<strong>${stu?.fname}</strong> returned "${bk?.title}"${tx.fine>0?` Fine ₹${tx.fine}`:''}`);
        closeM('mReturnBook');toast(`Returned!${tx.fine>0?' Fine: ₹'+tx.fine:''}`,'ok');refreshAll();updateBadges();
    }

    // ═══ FEES ═══
    let feeFiltVal='all',feeSrchVal='';
    let feePage=1, feePerPage=10;
    function renderFees(){
        const s=DB.students;
        const paid=s.filter(x=>x.feeStatus==='paid');const partial=s.filter(x=>x.feeStatus==='partial');
        const pend=s.filter(x=>x.feeStatus==='pending');const od=s.filter(x=>x.feeStatus==='overdue');
        const activeIds=new Set(s.map(x=>x.id));const activeInvs=DB.invoices.filter(i=>activeIds.has(i.studentId));document.getElementById('fc-c').textContent=fmt(activeInvs.reduce((a,i)=>a+i.paidAmt,0));document.getElementById('fc-cm').textContent=`${paid.length} fully paid`;
        document.getElementById('fc-pp').textContent=partial.length;document.getElementById('fc-ppm').textContent=`₹${partial.reduce((a,x)=>a+(x.netFee-x.paidAmt),0).toLocaleString()} balance due`;
        document.getElementById('fc-p').textContent=fmt(pend.reduce((a,x)=>a+x.netFee,0));document.getElementById('fc-pm').textContent=`${pend.length} students`;
        document.getElementById('fc-o').textContent=fmt(od.reduce((a,x)=>a+x.netFee,0));document.getElementById('fc-om').textContent=`${od.length} students (>7 days)`;
        document.getElementById('b-fee').textContent=pend.length+od.length+partial.length;
        let list=s.filter(x=>(feeFiltVal==='all'||x.feeStatus===feeFiltVal)&&(!feeSrchVal||`${x.fname} ${x.lname} ${x.id}`.toLowerCase().includes(feeSrchVal.toLowerCase())));
        const feeTotal=list.length, feePages=Math.ceil(feeTotal/feePerPage)||1;
        feePage=Math.min(feePage,feePages);
        const feeSl=list.slice((feePage-1)*feePerPage,feePage*feePerPage);
        document.getElementById('feeTable').innerHTML=feeSl.map(x=>{
            // ── Renewal data ──
            const stuRenewals=DB.invoices.filter(i=>i.studentId===x.id&&i.type&&i.type.startsWith('Renewal'));
            const renewCount=stuRenewals.length;
            const lastRenew=stuRenewals[0]||null; // most recent renewal (invoices sorted desc)
            const totalRenewAmt=stuRenewals.reduce((a,i)=>a+i.paidAmt,0);
            // ── Monthly fee data ──
            const monthlyInvs=DB.invoices.filter(i=>i.studentId===x.id&&i.type==='Monthly Fee').sort((a,b)=>(b.date||'').localeCompare(a.date||''));
            const curPaid=monthlyInvs.length?monthlyInvs[0].paidAmt:x.paidAmt;
            const curBal=monthlyInvs.length?monthlyInvs[0].balance:(x.netFee-x.paidAmt);
            const pctPaid=x.netFee>0?Math.round(curPaid/x.netFee*100):0;
            const discTxt=x.baseFee>x.netFee?`<div><span class="tag tor" style="font-size:9px">🎁 ₹${x.baseFee-x.netFee}</span><div style="font-size:9px;color:var(--tx3)">${x.discount?.reason||''}</div></div>`:'<span style="color:var(--tx3)">—</span>';
            const partialBar=x.feeStatus==='partial'?`<div class="fee-partial-wrap"><div class="fee-partial-bar"><div class="fee-partial-fill" style="width:${pctPaid}%"></div></div><div style="font-size:9px;color:var(--tx3);font-family:var(--fm)">${pctPaid}% paid</div></div>`:'';
            const rowClass=x.feeStatus==='overdue'?'fee-due-row':x.feeStatus==='partial'||x.feeStatus==='pending'?'fee-partial-row':'';
            // ── Renewal sub-row style ──
            const RS='background:rgba(61,111,240,.04);border-top:1px dashed rgba(61,111,240,.2)';
            const RL='font-size:9.5px;color:var(--ac);font-family:var(--fm);font-weight:600';
            const RV='font-size:9.5px;color:var(--ac);font-family:var(--fm);font-weight:700';
            const renewRow=renewCount>0?`
    <tr style="${RS}">
      <td style="padding:4px 13px 6px 13px">
        <div style="display:flex;align-items:center;gap:5px">
          <span style="font-size:13px">🔄</span>
          <div>
            <span style="${RL}">Renewal ×${renewCount}</span>
            <span style="font-size:9px;color:var(--tx3);margin-left:4px">${lastRenew?fmtDate(lastRenew.date):''}</span>
          </div>
        </div>
      </td>
      <td style="padding:4px 13px 6px"><span style="font-size:9px;color:var(--tx3)">—</span></td>
      <td style="padding:4px 13px 6px"><span style="${RV}">₹${lastRenew?lastRenew.amount:0}</span><div style="font-size:9px;color:var(--tx3)">per renewal</div></td>
      <td style="padding:4px 13px 6px"><span style="font-size:9px;color:var(--tx3)">—</span></td>
      <td style="padding:4px 13px 6px"><span style="${RV}">₹${lastRenew?lastRenew.netFee:0}</span><div style="font-size:9px;color:var(--tx3)">renewal fee</div></td>
      <td style="padding:4px 13px 6px"><span style="${RV}">₹${totalRenewAmt}</span><div style="font-size:9px;color:var(--tx3)">total renewed</div></td>
      <td style="padding:4px 13px 6px"><span style="color:var(--em);font-size:11px">✓ Clear</span></td>
      <td style="padding:4px 13px 6px"><span style="font-size:9px;color:var(--tx3)">${lastRenew?fmtDate(lastRenew.date):'—'}</span></td>
      <td style="padding:4px 13px 6px"><span class="tag trt" style="font-size:9px">🔄 Renewed</span></td>
      <td style="padding:4px 13px 6px"><span style="font-size:9px;color:var(--ac);font-family:var(--fm)">${fmtDate(x.dueDate)}</span></td>
      <td style="padding:4px 13px 6px"><span style="font-size:9px;color:var(--tx3)">—</span></td>
    </tr>`:'';
            return `<tr class="${rowClass}">
      <td><div class="si"><div class="sav" style="background:${x.color}">${((x.fname||"?")[0]+((x.lname||"")[0]||"")).toUpperCase()}</div><div><div style="font-weight:600;font-size:12.5px;cursor:pointer;color:var(--ac)" onclick="openStudentProfile('${x.id}')">${x.fname||""} ${x.lname||""}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${x.id}</div></div></div></td>
      <td>${bTag(x.batchId)}</td>
      <td><span style="font-family:var(--fm)">₹${x.baseFee}</span></td>
      <td>${discTxt}</td>
      <td><span style="font-family:var(--fm);font-weight:700;color:var(--em)">₹${x.netFee}</span></td>
      <td><div><span style="font-family:var(--fm);font-weight:700;color:var(--em)">₹${curPaid}</span>${partialBar}</div></td>
      <td>${curBal>0?`<div style="display:flex;align-items:center;gap:4px"><span class="fee-bal-badge">₹${curBal} DUE</span></div>`:`<span style="color:var(--em);font-size:12px">✓ Clear</span>`}</td>
      <td><span style="font-family:var(--fm);font-size:10.5px">${fmtDate(x.paidOn)}</span></td>
      <td><span class="tag ${x.feeStatus==='paid'?'tpd':x.feeStatus==='partial'?'tpart':x.feeStatus==='pending'?'tpn':'tod'}">${x.feeStatus==='paid'?'✓ Paid':x.feeStatus==='partial'?'◑ Partial':x.feeStatus==='pending'?'⏳ Pending':'🚨 Overdue'}</span></td>
      <td><span style="font-size:10.5px;font-family:var(--fm);color:${x.feeStatus==='overdue'?'var(--ro)':x.feeStatus==='pending'?'var(--gd)':'var(--tx3)'}">${fmtDate(x.dueDate)}</span></td>
      <td><div style="display:flex;gap:4px">
        ${x.feeStatus!=='paid'?`<button class="btn bp" style="font-size:10px;padding:3px 7px" onclick="qCollect('${x.id}')">Collect</button>`:'<span style="color:var(--em);font-size:11px">✓</span>'}
        <button class="btn bwa" style="font-size:10px;padding:3px 7px" onclick="waQuick('${x.id}','${x.feeStatus==='paid'?'fee_receipt':x.feeStatus==='partial'?'partial_payment':x.feeStatus==='overdue'?'fee_overdue':'fee_due'}')">💬</button>
        ${x.feeStatus!=='paid'?`<button class="btn bg" style="font-size:10px;padding:3px 7px;color:var(--ac);border-color:var(--ac)" onclick="sendUpiLink('${x.id}')">📱 UPI</button>`:''}
      </div></td>
    </tr>${renewRow}`;
        }).join('')||'<tr><td colspan="11"><div class="empty"><div class="ei">💰</div><div class="et">No records</div></div></td></tr>';
        document.getElementById('feePagI').textContent=`${feeSl.length} of ${feeTotal}`;
        let feePb='';for(let i=1;i<=feePages;i++) feePb+=`<div class="pb2 ${i===feePage?'active':''}" onclick="feePage=${i};renderFees()">${i}</div>`;
        document.getElementById('feePagB').innerHTML=feePb;
    }
    function feeFilt(f,el){feeFiltVal=f;feePage=1;document.querySelectorAll('#feeTabs .tab').forEach(t=>t.classList.remove('active'));el.classList.add('active');renderFees();}
    function feeSrch(v){feeSrchVal=v;feePage=1;renderFees();}
    function sendReminders(){const od=DB.students.filter(x=>x.feeStatus!=='paid');od.forEach(s=>addActivity('📣','rgba(196,125,43,.14)',`Reminder → <strong>${s.fname}</strong>`));toast(`Reminders sent to ${od.length}`,'ok');}
    function waBulkFee(){bulkSend('pending');navTo('whatsapp');}

    // FEE COLLECT
    function populateFeeModal(stuId){
        populateModal_cf();
        setTimeout(()=>{const s=DB.students.find(x=>x.id===stuId);if(s){document.getElementById('cf-stu').value=stuId;cfLoadStudent();}},50);
    }
    function populateModal_cf(){
        document.getElementById('cf-stu').innerHTML='<option value="">-- Select --</option>'+DB.students.filter(s=>s.feeStatus!=='paid').map(s=>{
            const bName=DB.batches.find(b=>b.id===s.batchId)?.name||'';
            return `<option value="${s.id}">${s.fname} ${s.lname}${bName?' · '+bName:''} — ₹${s.netFee} (${s.feeStatus})</option>`;
        }).join('');
        document.getElementById('cf-stu').onchange=cfLoadStudent;
        // Pre-fill paid date with today; reset discount
        const pdEl = document.getElementById('cf-paid-date'); if (pdEl && !pdEl.value) pdEl.value = new Date().toISOString().slice(0,10);
        const dEl  = document.getElementById('cf-disc');      if (dEl) dEl.value = '';

        // ── Discount field visibility based on permission ──────────────
        const discWrap = document.getElementById('cf-disc-wrap');
        if (discWrap) {
            const me = window._me;
            const isAdmin = !me || me.role === 'admin';
            const actP    = me?.actPerms || (me?.act_perms ? (typeof me.act_perms === 'string' ? JSON.parse(me.act_perms) : me.act_perms) : {});
            const canDisc = isAdmin || actP['apply_discount'] === true;
            const maxDisc = isAdmin ? 0 : (+me?.perm_discount_max || 0);

            discWrap.style.display = canDisc ? '' : 'none';
            if (canDisc && dEl) {
                if (maxDisc > 0) {
                    dEl.max = maxDisc;
                    dEl.placeholder = `0 – ₹${maxDisc.toLocaleString('en-IN')} max`;
                } else {
                    dEl.removeAttribute('max');
                    dEl.placeholder = '0';
                }
            }
        }
    }
    function cfLoadStudent(){
        const s=DB.students.find(x=>x.id===gv('cf-stu'));if(!s)return;
        document.getElementById('cf-tot').value=s.netFee;
        document.getElementById('cf-amt').value='';
        const bal=s.netFee-s.paidAmt;
        const info=document.getElementById('cf-status-info');

        // ── Multi-shift alert ─────────────────────────────────────────────
        // If same phone exists in other student records, warn staff to collect
        // each shift's fee separately — they are independent records.
        const otherShifts=s.phone?DB.students.filter(x=>x.phone===s.phone&&x.id!==s.id):[];
        const multiNote=otherShifts.length>0
            ?`<div style="padding:7px 11px;border-radius:var(--r2);border:1px solid rgba(124,58,237,.3);background:rgba(124,58,237,.06);margin-bottom:8px">
                <div style="font-size:11.5px;font-weight:600;color:var(--vi)">📋 Multi-Shift Student</div>
                <div style="font-size:11px;color:var(--tx2);margin-top:3px">Also enrolled in: ${otherShifts.map(x=>{const b=DB.batches.find(b=>b.id===x.batchId)?.name||'';return`<strong>${b||x.id}</strong> (${x.feeStatus})`;}).join(', ')}. Collect each shift's fee separately using the correct record.</div>
              </div>`
            :'';
        if(s.feeStatus==='partial'){
            info.classList.remove('hidden');
            info.innerHTML=multiNote+`<div style="padding:10px 13px;border-radius:var(--r2);border:1px solid rgba(58,122,176,.3);background:rgba(58,122,176,.06)">
      <div style="font-size:12px;font-weight:600;margin-bottom:4px;color:var(--sk)">◑ Partial Payment on Record</div>
      <div style="font-size:11.5px;color:var(--tx2)">Net Fee: <strong>₹${s.netFee}</strong> | Paid: <strong style="color:var(--em)">₹${s.paidAmt}</strong> | <strong style="color:var(--ro)">Balance: ₹${bal}</strong></div>
      <div style="height:6px;background:var(--sf2);border-radius:3px;overflow:hidden;margin:6px 0"><div style="width:${Math.round(s.paidAmt/s.netFee*100)}%;height:100%;background:linear-gradient(90deg,var(--em),#4ead82);border-radius:3px"></div></div>
      <div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${Math.round(s.paidAmt/s.netFee*100)}% paid so far</div>
    </div>`;
            document.getElementById('cf-amt').value=bal;
        } else if(s.feeStatus==='overdue'){
            info.classList.remove('hidden');
            info.innerHTML=multiNote+`<div style="padding:8px 12px;border-radius:var(--r2);border:1px solid rgba(192,68,79,.3);background:rgba(192,68,79,.06)"><div style="font-size:12px;font-weight:600;color:var(--ro)">🚨 Fee Overdue since ${fmtDate(s.dueDate)}</div><div style="font-size:11px;color:var(--tx2)">Amount due: ₹${s.netFee}</div></div>`;
            document.getElementById('cf-amt').value=s.netFee;
        } else if(s.baseFee>s.netFee){
            info.classList.remove('hidden');
            info.innerHTML=multiNote+`<div style="padding:8px 12px;border-radius:var(--r2);border:1px solid rgba(230,126,34,.3);background:rgba(230,126,34,.06)"><div style="font-size:12px;font-weight:600;color:var(--or)">🎁 Discount Applied: ₹${s.baseFee-s.netFee}</div><div style="font-size:11px;color:var(--tx2)">Full fee: ₹${s.baseFee} → Net: ₹${s.netFee} (${s.discount?.reason||''})</div></div>`;
            document.getElementById('cf-amt').value=s.netFee;
        } else {
            info.classList.toggle('hidden', !multiNote);
            info.innerHTML=multiNote;
            document.getElementById('cf-amt').value=s.netFee;
        }
        document.getElementById('cf-balance-note').classList.add('hidden');
    }
    function cfCalcBalance(){
        const s=DB.students.find(x=>x.id===gv('cf-stu'));if(!s)return;
        const tot=s.netFee;const now=+gv('cf-amt')||0;const remaining=tot-s.paidAmt;const totalPaid=s.paidAmt+now;const bal=tot-totalPaid;
        const note=document.getElementById('cf-balance-note');
        if(now>remaining&&remaining>0){
            note.classList.remove('hidden');
            note.innerHTML=`<div style="font-size:12px;font-weight:600;color:var(--ro);margin-bottom:4px">⚠️ Overpayment Warning</div><div style="font-size:11.5px">Remaining balance is only <strong style="color:var(--ro)">₹${remaining}</strong>. Entering ₹${now} will collect ₹${remaining} and discard ₹${now-remaining}.<br><span style="color:var(--tx3);font-size:10.5px">If this student is enrolled in multiple shifts, collect the second shift fee separately by selecting that student record.</span></div>`;
        } else if(now>0&&bal>0){
            note.classList.remove('hidden');
            note.innerHTML=`<div style="font-size:12px;font-weight:600;color:var(--or);margin-bottom:4px">⚡ Partial Payment</div><div style="font-size:11.5px">Net Fee: ₹${tot} | Paying now: ₹${now} | <strong style="color:var(--ro)">Balance: ₹${bal}</strong></div><div style="font-size:10.5px;color:var(--tx3);margin-top:3px">Status: <strong>Partial</strong></div>`;
        } else {
            note.classList.add('hidden');
        }
    }
    function toggleSplit(){
        const m=gv('cf-mode');
        const isSplit=m==='split'||m==='split2';
        // Always keep cf-amt (Amount Paying) visible — partial students need to adjust it
        const refRow=document.getElementById('cf-ref');
        if(refRow) refRow.closest('div.flex-col').style.display=isSplit?'none':'flex';
        document.getElementById('payNormal').style.display = isSplit ? 'none' : 'grid';
        document.getElementById('paySplit').classList.toggle('hidden', !isSplit);
        if(isSplit)calcSplitRem();
    }
    function calcSplitRem(){
        // Use cf-amt (amount being paid now) as split total, not full net fee
        const tot=+gv('cf-amt')||+gv('cf-tot')||0;const a1=+gv('cf-a1')||0;const rem=Math.max(0,tot-a1);
        document.getElementById('cf-a2').value=rem;
        document.getElementById('splitNote').textContent=`Total: ₹${tot} | Mode 1: ₹${a1} | Mode 2: ₹${rem}`;
    }
    // ═══ INVOICES ═══
    let invPage=1, invPerPage=10;
    function renderInv(){
        document.getElementById('invCount').textContent=`${DB.invoices.length} invoice(s)`;
        document.getElementById('gi-stu').innerHTML='<option value="">-- Select --</option>'+DB.students.map(s=>`<option value="${s.id}">${s.fname} ${s.lname}</option>`).join('');
        // ── Invoice revenue summary bar ──
        const _liveInvs = DB.invoices.filter(i=> !!DB.students.find(x=>x.id===i.studentId));
        const _deadInvs = DB.invoices.filter(i=> !DB.students.find(x=>x.id===i.studentId));
        const _livePaid        = _liveInvs.filter(i=>i.status==='paid').reduce((a,i)=>a+i.paidAmt,0);
        const _livePartial     = _liveInvs.filter(i=>i.status==='partial').reduce((a,i)=>a+i.paidAmt,0);
        const _livePartialBal  = _liveInvs.filter(i=>i.status==='partial').reduce((a,i)=>a+i.balance,0);
        const _livePaidCnt     = _liveInvs.filter(i=>i.status==='paid').length;
        const _livePartialCnt  = _liveInvs.filter(i=>i.status==='partial').length;
        const _liveTotal = _livePaid + _livePartial;
        const _deletedRev   = _deadInvs.reduce((a,i)=>a+i.paidAmt,0);
        const _deletedCount = _deadInvs.length;
        const _summaryEl=document.getElementById('invRevSummary');
        if(_summaryEl) _summaryEl.innerHTML=`
        <div style="display:flex;flex-wrap:wrap;gap:10px;padding:13px 18px;background:var(--sf2);border-bottom:1px solid var(--br);align-items:center">

          <div style="display:flex;align-items:center;gap:9px;padding:8px 16px;background:linear-gradient(135deg,#f0fdf4,#dcfce7);border:2px solid #86efac;border-radius:22px;box-shadow:0 2px 8px rgba(22,163,74,.15)">
            <span class="mi sm" style="color:#15803d">person</span>
            <div>
              <div style="font-size:9px;font-family:var(--fm);font-weight:700;color:#15803d;letter-spacing:.8px;text-transform:uppercase;line-height:1">Live Students</div>
              <div style="font-size:15px;font-weight:800;color:#14532d;font-family:var(--fm);line-height:1.3">₹${_liveTotal.toLocaleString('en-IN')}</div>
            </div>
          </div>

          <div style="width:1px;height:32px;background:var(--br);flex-shrink:0"></div>

          <div style="display:flex;align-items:center;gap:7px;padding:7px 13px;background:#fff;border:1.5px solid var(--cg);border-radius:20px;box-shadow:0 1px 3px rgba(0,0,0,.06)">
            <span style="width:8px;height:8px;border-radius:50%;background:#16a34a;box-shadow:0 0 0 2px rgba(22,163,74,.2);flex-shrink:0"></span>
            <div>
              <div style="font-size:11.5px;font-weight:800;color:#15803d;font-family:var(--fm);line-height:1">₹${_livePaid.toLocaleString('en-IN')}</div>
              <div style="font-size:9px;color:var(--tx3);line-height:1.4">Fully Paid · ${_livePaidCnt} invoice${_livePaidCnt!==1?'s':''}</div>
            </div>
          </div>

          ${_livePartial>0?`<div style="display:flex;align-items:center;gap:7px;padding:7px 13px;background:#fff;border:1.5px solid var(--ca2);border-radius:20px;box-shadow:0 1px 3px rgba(0,0,0,.06)">
            <span style="width:8px;height:8px;border-radius:50%;background:#d97706;box-shadow:0 0 0 2px rgba(217,119,6,.2);flex-shrink:0"></span>
            <div>
              <div style="font-size:11.5px;font-weight:800;color:#92400e;font-family:var(--fm);line-height:1">₹${_livePartial.toLocaleString('en-IN')}</div>
              <div style="font-size:9px;color:var(--tx3);line-height:1.4">Partial · ${_livePartialCnt} invoice${_livePartialCnt!==1?'s':''} · <span style="color:var(--ro);font-weight:600">₹${_livePartialBal.toLocaleString('en-IN')} still due</span></div>
            </div>
          </div>`:''}

          ${_deletedRev>0?`<div style="display:flex;align-items:center;gap:7px;padding:7px 13px;background:#fff8f8;border:1.5px dashed rgba(192,68,79,.45);border-radius:20px;box-shadow:0 1px 3px rgba(0,0,0,.05);opacity:.85">
            <span class="mi sm" style="color:#c0444f">person_remove</span>
            <div>
              <div style="font-size:11.5px;font-weight:800;color:#9f1239;font-family:var(--fm);line-height:1">₹${_deletedRev.toLocaleString('en-IN')}</div>
              <div style="font-size:9px;color:var(--tx3);line-height:1.4">${_deletedCount} deleted student invoice${_deletedCount!==1?'s':''}</div>
            </div>
          </div>`:''}

        </div>`;
        const invTotal=DB.invoices.length, invPages=Math.ceil(invTotal/invPerPage)||1;
        invPage=Math.min(invPage,invPages);
        const invSl=DB.invoices.slice((invPage-1)*invPerPage,invPage*invPerPage);
        document.getElementById('invTable').innerHTML=invSl.length?invSl.map(inv=>{
            const s=DB.students.find(x=>x.id===inv.studentId);
            const deleted=!s;
            const balCell=inv.balance>0
                ?(deleted
                    ?`<span style="font-family:var(--fm);font-size:11px;color:var(--tx3)">₹${inv.balance}</span>`
                    :`<span class="fee-bal-badge">₹${inv.balance}</span>`)
                :`<span style="color:var(--em);font-size:11px">✓</span>`;
            return `<tr style="${deleted?'opacity:.75;background:rgba(192,68,79,.03)':''}"><td><span style="font-family:var(--fm);font-weight:700;color:var(--ac)">${inv.id}</span></td>
    <td>${s?`<div class="si"><div class="sav" style="background:${s.color}">${(s.fname?.[0]||'')+(s.lname?.[0]||'')}</div><span>${s.fname} ${s.lname}</span></div>`:deleted?`<span style="display:inline-flex;align-items:center;gap:4px;background:rgba(192,68,79,.10);border:1px solid rgba(192,68,79,.25);color:#c0444f;font-size:10px;font-weight:600;padding:3px 8px;border-radius:5px;font-style:normal">🗑 Deleted Student</span>`:'—'}</td>
    <td><span class="tag tac" style="font-size:9px">${inv.type}</span></td>
    <td><span style="font-family:var(--fm)">₹${inv.baseFee||inv.amount}</span></td>
    <td>${inv.discount>0?`<span class="tag tor" style="font-size:9px">🎁 -₹${inv.discount}</span>`:'<span style="color:var(--tx3)">—</span>'}</td>
    <td><span style="font-family:var(--fm);font-weight:700">₹${inv.amount}</span></td>
    <td>${balCell}</td>
    <td><span style="font-family:var(--fm);font-size:10.5px">${fmtDate(inv.date)}</span></td>
    <td><span style="font-size:11px">${inv.mode}</span></td>
    <td><span class="tag ${inv.status==='paid'?'tpd':'tpart'}">${inv.status==='paid'?'● Paid':'◑ Partial'}</span></td>
    <td><button class="btn bg" style="font-size:10px;padding:3px 7px" onclick="printInv('${inv.id}')"><span class="mi sm">print</span>Print</button></td></tr>`;
        }).join(''):'<tr><td colspan="11"><div class="empty"><div class="ei">🧾</div><div class="et">No invoices yet</div></div></td></tr>';
        document.getElementById('invPagI').textContent=`${invSl.length} of ${invTotal}`;
        let invPb='';for(let i=1;i<=invPages;i++) invPb+=`<div class="pb2 ${i===invPage?'active':''}" onclick="invPage=${i};renderInv()">${i}</div>`;
        document.getElementById('invPagB').innerHTML=invPb;
    }
    function autoFillInv(){const s=DB.students.find(x=>x.id===gv('gi-stu'));if(s)document.getElementById('gi-am').value=s.netFee;}
    function printInv(invId){
        const inv=DB.invoices.find(x=>x.id===invId);const s=DB.students.find(x=>x.id===inv.studentId);const b=s?DB.batches.find(bt=>bt.id===s.batchId):null;
        const logoHtml=DB.settings.logoUrl?`<img src="${DB.settings.logoUrl}" style="height:52px;width:52px;object-fit:contain;border-radius:8px;margin-right:14px;flex-shrink:0" alt="Logo">`:'<div style="width:52px;height:52px;border-radius:10px;background:linear-gradient(135deg,#3d6ff0,#7c3aed);display:flex;align-items:center;justify-content:center;font-size:24px;margin-right:14px;flex-shrink:0">📚</div>';
        const w=window.open('','_blank');
        w.document.write(`<html><head><title>Invoice ${inv.id}</title><style>body{font-family:sans-serif;padding:40px;color:#0f172a;max-width:600px;margin:auto}.hd{border-bottom:2px solid #3d6ff0;padding-bottom:16px;margin-bottom:20px}.hd-inner{display:flex;align-items:center}.logo{font-size:22px;font-weight:700;color:#3d6ff0}.row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #eee}.tot{font-weight:700;font-size:18px;color:#3d6ff0}.ok{background:#f0fdf4;color:#166534;display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px}.partial{background:#eff4ff;color:#1e40af;display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px}.disc{background:rgba(230,126,34,.08);border:1px solid rgba(230,126,34,.2);border-radius:8px;padding:10px;margin:10px 0}</style></head><body>
  <div class="hd"><div class="hd-inner">${logoHtml}<div><div class="logo">${DB.settings.name}</div><div style="font-size:12px;color:#888;margin-top:4px">${DB.settings.addr} · ${DB.settings.phone}</div></div></div></div>
  <div style="display:flex;justify-content:space-between;margin-bottom:20px"><div><div style="font-size:20px;font-weight:700">INVOICE</div><div style="font-size:13px;color:#888">${inv.id}</div></div><div style="text-align:right"><div style="font-size:13px">${fmtDate(inv.date)}</div><div class="${inv.status==='paid'?'ok':'partial'}">${inv.status==='paid'?'✓ Paid':'◑ Partial'}</div></div></div>
  <div style="background:#f9f7f4;padding:14px;border-radius:8px;margin-bottom:16px"><div style="font-weight:600;margin-bottom:6px">Student</div><div style="font-size:13px">${s?.fname} ${s?.lname} · ${s?.id}</div><div style="font-size:12px;color:#888">${b?.name||''} · ${s?.seatType?.toUpperCase()} Seat ${s?.seat||''}</div></div>
  <div class="row"><span>Description</span><span>Amount</span></div>
  <div class="row"><span>${inv.type} – ${inv.month}</span><span>₹${inv.baseFee||inv.amount}</span></div>
  ${inv.discount>0?`<div class="disc"><strong>🎁 Discount Applied: -₹${inv.discount}</strong><br><span style="font-size:12px;color:#888">${s?.discount?.reason||''}</span></div>`:''}
  ${inv.discount>0?`<div class="row"><span>Net Fee (after discount)</span><span style="color:#3a7d5e;font-weight:700">₹${inv.netFee||inv.amount}</span></div>`:''}
  <div class="row"><span>Amount Paid Now</span><span>₹${inv.amount}</span></div>
  <div class="row tot"><span>Total Paid</span><span>₹${inv.paidAmt||inv.amount}</span></div>
  ${inv.balance>0?`<div style="background:rgba(192,68,79,.08);border:1px solid rgba(192,68,79,.2);border-radius:8px;padding:12px;margin-top:12px"><strong>⚠ Balance Due: ₹${inv.balance}</strong><br><span style="font-size:12px">Please clear by due date</span></div>`:''}
  <div style="margin-top:16px;font-size:12px;color:#888">Mode: ${inv.mode}</div>
  <div style="margin-top:40px;text-align:center;font-size:11px;color:#aaa">Thank you · ${DB.settings.name}</div>
  <script>window.print();<\/script></body></html>`);
    }

    // ═══ EXPENSES ═══
    function renderExp(){
        const cf=document.getElementById('exCatF')?.value||'all';
        const list=DB.expenses.filter(e=>cf==='all'||e.category===cf);
        const rev=DB.invoices.reduce((a,i)=>a+i.paidAmt,0);
        const allExp=DB.expenses.reduce((a,e)=>a+e.amount,0);
        document.getElementById('ex-t').textContent=fmt(list.reduce((a,e)=>a+e.amount,0));
        document.getElementById('ex-r').textContent=fmt(rev);
        const p=rev-allExp;document.getElementById('ex-p').textContent=fmt(Math.abs(p));document.getElementById('ex-p').style.color=p>=0?'var(--em)':'var(--ro)';
        document.getElementById('expList').innerHTML=list.map(e=>`<div class="ei2"><div class="eic" style="background:rgba(74,124,111,.1)">${e.emoji}</div><div style="flex:1"><div class="en2">${e.name}</div><div class="ed">${fmtDate(e.date)} · ${e.category}</div></div><div class="ea ea-d">-₹${e.amount.toLocaleString()}</div><button class="btn bd" style="font-size:10px;padding:3px 6px;margin-left:7px" onclick="delExp('${e.id}')"><span class="mi sm">close</span></button></div>`).join('')||'<div class="empty"><div class="ei">💸</div><div class="et">No expenses</div></div>';
    }
    function delExp(id){DB.expenses=DB.expenses.filter(e=>e.id!==id);toast('Removed','wn');renderExp();}
    function addExp(){
        const nm=gv('ex-nm'),am=+gv('ex-am');if(!nm||!am)return toast('Fill required','er');
        const emjs={Utilities:'⚡',Staff:'👨‍💼',Maintenance:'🔧',Supplies:'📦',Books:'📚',Other:'<span class="mi lg" style="color:#92400e">payments</span>'};
        DB.expenses.push({id:'EX-'+Date.now(),name:nm,amount:am,category:gv('ex-ca'),date:new Date().toISOString().slice(0,10),notes:gv('ex-nt'),emoji:emjs[gv('ex-ca')]||'<span class="mi lg" style="color:#92400e">payments</span>'});
        addActivity('<span class="mi lg" style="color:#9a3412">account_balance_wallet</span>','rgba(196,125,43,.14)',`Expense: <strong>${nm}</strong> ₹${am.toLocaleString()}`);
        closeM('mExpense');toast('Expense added!','ok');renderExp();
    }

    // ═══ ANALYTICS ═══
    function renderAnal(){
        const s=DB.students;const paid=s.filter(x=>x.feeStatus==='paid');
        const rev=DB.invoices.reduce((a,i)=>a+i.paidAmt,0);
        const iss=DB.transactions.filter(t=>t.status!=='returned');const od=DB.transactions.filter(t=>t.status==='overdue');
        const bks=DB.books.reduce((a,b)=>a+b.copies,0);const prs=Object.values(DB.attendance).filter(v=>v==='present').length;
        document.getElementById('analCards').innerHTML=`
    <div class="panel"><div class="pb"><div class="s-lb">Revenue YTD</div><div class="s-vl" style="color:var(--em)">${fmt(rev*3)}</div></div></div>
    <div class="panel"><div class="pb"><div class="s-lb">Fee Collection Rate</div><div class="s-vl">${s.length?Math.round(paid.length/s.length*100):0}%</div></div></div>
    <div class="panel"><div class="pb"><div class="s-lb">Avg Attendance</div><div class="s-vl">${s.length?Math.round(prs/s.length*100):0}%</div></div></div>
    <div class="panel"><div class="pb"><div class="s-lb">Book Utilization</div><div class="s-vl">${bks?Math.round(iss.length/bks*100):0}%</div></div></div>
    <div class="panel"><div class="pb"><div class="s-lb">Overdue Rate</div><div class="s-vl" style="color:var(--ro)">${iss.length?Math.round(od.length/iss.length*100):0}%</div></div></div>
    <div class="panel"><div class="pb"><div class="s-lb">Net Profit</div><div class="s-vl" style="color:var(--ac)">${fmt(rev-DB.expenses.reduce((a,e)=>a+e.amount,0))}</div></div></div>`;
        const rData=[155000,162000,rev,rev*0.5];const rMax=Math.max(...rData,1);
        document.getElementById('revChart').innerHTML=rData.map((v,i)=>`<div class="cbar" style="flex:1;height:${Math.round(v/rMax*100)}%;background:var(--ac);opacity:${i===3?.4:.8};border-radius:4px 4px 0 0"><div class="tt">₹${v.toLocaleString()}</div></div>`).join('');
        document.getElementById('batchAnal').innerHTML=DB.batches.map(b=>{const p=Math.round(b.occupied/b.total*100);const fc=p>=80?'sf-r':p>=50?'sf-y':'sf-g';return`<div style="margin-bottom:10px"><div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:3px"><span>${b.name}</span><span style="font-family:var(--fm)">${b.occupied}/${b.total} (${p}%)</span></div><div class="sbar"><div class="sfill ${fc}" style="width:${p}%"></div></div></div>`;}).join('');
    }

    // ═══ REPORTS ═══
    // ═══ ENHANCED REPORTS ENGINE ═══
    let _rptType = '';
    let _rptData = []; // holds current filtered export data

    function openReport(type) {
        _rptType = type;
        // populate filter dropdowns
        _buildFilterOptions(type);
        // show/hide relevant filters
        _configureFilters(type);
        document.getElementById('rptFilters').style.display = 'block';
        document.getElementById('rptOut').style.display = 'block';
        applyRptFilters();
        document.getElementById('rptOut').scrollIntoView({ behavior: 'smooth' });
    }

    function closeReport() {
        _rptType = '';
        document.getElementById('rptOut').style.display = 'none';
        document.getElementById('rptFilters').style.display = 'none';
    }

    function _buildFilterOptions(type) {
        // Month dropdown from invoices/expenses dates
        const monthSel = document.getElementById('flt-month');
        const monthsSet = new Set();
        const _normM = (val, fallback) => {
            if (/^\d{4}-\d{2}/.test(val||'')) return (val||'').slice(0,7);
            if (/^[A-Za-z]+ \d{4}$/.test(val||'')) { const d=new Date(val); if(!isNaN(d)) return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}`; }
            if (/^\d{4}-\d{2}/.test(fallback||'')) return (fallback||'').slice(0,7);
            return '';
        };
        DB.invoices.forEach(i => { const m=_normM(i.month,i.date); if(m) monthsSet.add(m); });
        DB.expenses.forEach(e => { const m=_normM(null,e.date); if(m) monthsSet.add(m); });
        DB.students.forEach(s => { const m=_normM(null,s.joinDate); if(m) monthsSet.add(m); });
        const months = [...monthsSet].sort().reverse();
        monthSel.innerHTML = '<option value="">All Months</option>' + months.map(m => {
            const [y, mo] = m.split('-');
            const label = new Date(+y, +mo-1).toLocaleString('en-IN', { month: 'long', year: 'numeric' });
            return `<option value="${m}">${label}</option>`;
        }).join('');

        // Batch dropdown
        const batchSel = document.getElementById('flt-batch');
        batchSel.innerHTML = '<option value="">All Batches</option>' + DB.batches.map(b => `<option value="${b.id}">${b.name}</option>`).join('');

        // Expense category
        const catSel = document.getElementById('flt-cat');
        const cats = [...new Set(DB.expenses.map(e => e.category).filter(Boolean))];
        catSel.innerHTML = '<option value="">All Categories</option>' + cats.map(c => `<option value="${c}">${c}</option>`).join('');
    }

    function _configureFilters(type) {
        const show = (id, visible) => { const el=document.getElementById(id); if(el) el.style.display=visible?'flex':'none'; };
        show('flt-month-wrap',  ['monthly','expense','fee','outstanding'].includes(type));
        show('flt-status-wrap', ['fee','outstanding','student'].includes(type));
        show('flt-batch-wrap',  ['fee','outstanding','attendance','student','batch'].includes(type));
        show('flt-cat-wrap',    type==='expense');
        show('flt-roster-wrap', type==='student');
    }

    async function applyRptFilters() {
        if (!_rptType) return;
        const month  = document.getElementById('flt-month')?.value  || '';
        const status = document.getElementById('flt-status')?.value || '';
        const batch  = document.getElementById('flt-batch')?.value  || '';
        const cat    = document.getElementById('flt-cat')?.value    || '';

        const titles = { monthly:'Monthly Summary', fee:'Fee Report', outstanding:'Outstanding Dues',
            batch:'Batch-wise Summary', books:'Book Inventory', attendance:'Attendance',
            expense:'Expense Report', student:'Student Directory' };
        document.getElementById('rptTitle').textContent = titles[_rptType] || 'Report';

        let html = '', statsHtml = '', metaTxt = '';
        const tbl = (cols, rows, totals) => {
            const head = `<thead><tr>${cols.map(c=>`<th style="padding:8px 12px;text-align:left;background:var(--sf2);color:var(--tx3);font-size:9px;text-transform:uppercase;font-family:var(--fm);border-bottom:1px solid var(--br);white-space:nowrap">${c}</th>`).join('')}</tr></thead>`;
            const body = `<tbody>${rows.map((r,i)=>`<tr style="border-bottom:1px solid var(--br);background:${i%2?'var(--sf2)':'var(--sf)'}">${r.map(c=>`<td style="padding:8px 12px;font-size:12px;vertical-align:middle">${c??'—'}</td>`).join('')}</tr>`).join('')}</tbody>`;
            const foot = totals ? `<tfoot><tr style="background:var(--sf3);font-weight:700">${totals.map(c=>`<td style="padding:8px 12px;font-size:12px;border-top:2px solid var(--br)">${c??''}</td>`).join('')}</tr></tfoot>` : '';
            return `<div class="tw"><table style="width:100%;border-collapse:collapse">${head}${foot}${body}</table></div>`;
        };
        const statCard = (lb,vl,col) => `<div class="sc" style="--ca:${col};margin-bottom:0"><div class="s-lb">${lb}</div><div class="s-vl" style="color:${col}">${vl}</div></div>`;
        const feeTag = st => {const m={paid:'tpd',pending:'tpn',partial:'tpart',overdue:'tod'};return `<span class="tag ${m[st]||'tac'}">${st}</span>`;};
        const inMonth = (dateStr) => !month || (dateStr||'').startsWith(month);

        if (_rptType === 'monthly') {
            // Normalize any month string to YYYY-MM format
            const toYYYYMM = (val, fallbackDate) => {
                if (!val && !fallbackDate) return '';
                if (/^\d{4}-\d{2}/.test(val||'')) return (val||'').slice(0,7);
                if (/^[A-Za-z]+ \d{4}$/.test(val||'')) {
                    const d = new Date(val);
                    if (!isNaN(d)) return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}`;
                }
                if (fallbackDate && /^\d{4}-\d{2}/.test(fallbackDate)) return fallbackDate.slice(0,7);
                return '';
            };

            const byMonth = {};
            DB.invoices.forEach(inv => {
                const m = toYYYYMM(inv.month, inv.date);
                if (!m || (month && m !== month)) return;
                if (!byMonth[m]) byMonth[m] = { rev: 0, count: 0 };
                byMonth[m].rev += inv.paidAmt;
                byMonth[m].count++;
            });
            const byMonthExp = {};
            DB.expenses.forEach(e => {
                const m = toYYYYMM(null, e.date);
                if (!m || (month && m !== month)) return;
                if (!byMonthExp[m]) byMonthExp[m] = 0;
                byMonthExp[m] += e.amount;
            });
            const allMonths = [...new Set([...Object.keys(byMonth),...Object.keys(byMonthExp)])].sort().reverse();
            const totalRev  = allMonths.reduce((a,m) => a+(byMonth[m]?.rev||0), 0);
            const totalExp  = allMonths.reduce((a,m) => a+(byMonthExp[m]||0), 0);
            const totalPft  = totalRev - totalExp;
            statsHtml = `<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:14px 16px 0">
                ${statCard('Total Revenue', fmt(totalRev), 'var(--em)')}
                ${statCard('Total Expenses', fmt(totalExp), 'var(--ro)')}
                ${statCard('Net Profit', fmt(totalPft), totalPft>=0?'var(--ac)':'var(--ro)')}
            </div>`;
            _rptData = allMonths.map(m => {
                const [y,mo] = m.split('-');
                const label = new Date(+y, +mo-1).toLocaleString('en-IN',{month:'long',year:'numeric'});
                const rev = byMonth[m]?.rev||0, exp = byMonthExp[m]||0;
                return [label, fmt(rev), fmt(exp), fmt(rev-exp), byMonth[m]?.count||0];
            });

            // Build clickable summary table
            const thS = 'padding:8px 12px;text-align:left;background:var(--sf2);color:var(--tx3);font-size:9px;text-transform:uppercase;font-family:var(--fm);border-bottom:1px solid var(--br);white-space:nowrap';
            const head = `<thead><tr>
                <th style="${thS}">Month</th><th style="${thS}">Revenue</th>
                <th style="${thS}">Expenses</th><th style="${thS}">Profit / Loss</th>
                <th style="${thS}">Invoices</th><th style="${thS}">Detail</th>
            </tr></thead>`;
            const foot = `<tfoot><tr style="background:var(--sf3);font-weight:700">
                <td style="padding:8px 12px;font-size:12px;border-top:2px solid var(--br)">TOTAL</td>
                <td style="padding:8px 12px;font-size:12px;border-top:2px solid var(--br);color:var(--em)">${fmt(totalRev)}</td>
                <td style="padding:8px 12px;font-size:12px;border-top:2px solid var(--br);color:var(--ro)">${fmt(totalExp)}</td>
                <td style="padding:8px 12px;font-size:12px;font-weight:700;border-top:2px solid var(--br)">${fmt(totalPft)}</td>
                <td colspan="2" style="border-top:2px solid var(--br)"></td>
            </tr></tfoot>`;
            const bodyRows = allMonths.map((m,i) => {
                const [y,mo] = m.split('-');
                const label = new Date(+y,+mo-1).toLocaleString('en-IN',{month:'long',year:'numeric'});
                const rev = byMonth[m]?.rev||0, exp = byMonthExp[m]||0, pft = rev-exp;
                const cnt = byMonth[m]?.count||0;
                return `<tr style="border-bottom:1px solid var(--br);background:${i%2?'var(--sf2)':'var(--sf)'};cursor:pointer" onclick="drillDownMonth('${m}')" title="View all invoices for ${label}">
                    <td style="padding:8px 12px;font-size:12px;font-weight:600">${label}</td>
                    <td style="padding:8px 12px;font-size:12px;color:var(--em);font-weight:700">₹${rev.toLocaleString('en-IN')}</td>
                    <td style="padding:8px 12px;font-size:12px;color:var(--ro)">₹${exp.toLocaleString('en-IN')}</td>
                    <td style="padding:8px 12px;font-size:12px;font-weight:700;color:${pft>=0?'var(--ac)':'var(--ro)'}">₹${Math.abs(pft).toLocaleString('en-IN')} ${pft<0?'▼':'▲'}</td>
                    <td style="padding:8px 12px;font-size:12px">${cnt}</td>
                    <td style="padding:8px 12px"><button class="btn bg" style="font-size:10px;padding:3px 9px" onclick="event.stopPropagation();drillDownMonth('${m}')"><span class="mi sm">open_in_new</span> View</button></td>
                </tr>`;
            }).join('');
            html = `<div class="tw"><table style="width:100%;border-collapse:collapse">${head}${foot}<tbody>${bodyRows}</tbody></table></div>
                <div style="margin-top:8px;padding:8px 14px;font-size:11px;color:var(--tx3);background:var(--sf2);border-radius:var(--r2);border:1px solid var(--br)">
                    💡 Click any row or <strong>View</strong> to see every invoice, payment date, discount and expense breakdown for that month.
                </div>`;
            metaTxt = `${allMonths.length} month(s) — click a row to drill down`;
        }

        else if (_rptType === 'fee') {
            let students = DB.students;
            if (batch)  students = students.filter(s => s.batchId == batch);
            if (status) students = students.filter(s => s.feeStatus === status);
            if (month)  students = students.filter(s => (s.joinDate||'').startsWith(month) || (s.dueDate||'').startsWith(month));
            const totalNet  = students.reduce((a,s) => a + s.netFee, 0);
            const totalPaid = students.reduce((a,s) => a + s.paidAmt, 0);
            const totalBal  = students.reduce((a,s) => a + (s.netFee - s.paidAmt), 0);
            statsHtml = `<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;padding:14px 16px 0">
                ${statCard('Students', students.length, 'var(--ac)')}
                ${statCard('Net Fee Total', fmt(totalNet), 'var(--tx)')}
                ${statCard('Collected', fmt(totalPaid), 'var(--em)')}
                ${statCard('Outstanding', fmt(totalBal), 'var(--ro)')}
            </div>`;
            // Get most recent paid_date from invoices for each student
            const latestPaidDate = sid => {
                const matches = DB.invoices.filter(i => i.studentId === sid && i.paidDate)
                    .sort((a,b) => (b.paidDate||'').localeCompare(a.paidDate||''));
                return matches.length ? matches[0].paidDate : null;
            };
            const fmtD = d => d ? new Date(d).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}) : '—';
            _rptData = students.map(s => {
                const pd = latestPaidDate(s.id) || s.paidOn || '';
                return [`${s.fname} ${s.lname}`, batchName(s.batchId), `₹${s.baseFee}`,
                    s.baseFee>s.netFee?`₹${s.baseFee-s.netFee}`:'—', `₹${s.netFee}`,
                    `₹${s.paidAmt}`, `₹${s.netFee-s.paidAmt}`, s.feeStatus, pd||'—', s.dueDate||'—'];
            });
            html = tbl(
                ['Student','Batch','Base Fee','Discount','Net Fee','Paid','Balance','Status','Paid On','Due Date'],
                students.map(s => {
                    const bal = s.netFee - s.paidAmt;
                    const pd  = latestPaidDate(s.id) || s.paidOn;
                    return [
                        `${s.fname} ${s.lname}`, batchName(s.batchId), fmt(s.baseFee),
                        s.baseFee>s.netFee ? fmt(s.baseFee-s.netFee) : '—',
                        fmt(s.netFee), fmt(s.paidAmt),
                        `<strong style="color:${bal>0?'var(--ro)':'var(--em)'}">₹${bal}</strong>`,
                        feeTag(s.feeStatus),
                        pd ? `<span style="color:var(--ac)">${fmtD(pd)}</span>` : '<span style="color:var(--tx3)">—</span>',
                        s.dueDate||'—'
                    ];
                }),
                ['','','','',fmt(totalNet),fmt(totalPaid),fmt(totalBal),'','','']
            );
            metaTxt = `${students.length} students`;
        }

        else if (_rptType === 'outstanding') {
            let students = DB.students.filter(s => s.feeStatus !== 'paid' && s.netFee - s.paidAmt > 0);
            if (batch)  students = students.filter(s => s.batchId == batch);
            if (month)  students = students.filter(s => (s.dueDate||'').startsWith(month));
            students = students.sort((a,b) => (b.netFee-b.paidAmt)-(a.netFee-a.paidAmt));
            const totalBal = students.reduce((a,s)=>a+(s.netFee-s.paidAmt),0);
            const overdueCnt = students.filter(s=>s.feeStatus==='overdue').length;
            statsHtml = `<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:14px 16px 0">
                ${statCard('With Balance', students.length, 'var(--or)')}
                ${statCard('Overdue', overdueCnt, 'var(--ro)')}
                ${statCard('Total Outstanding', fmt(totalBal), 'var(--ro)')}
            </div>`;
            const today = new Date();
            _rptData = students.map(s => {
                const daysOD = s.dueDate ? Math.max(0, Math.floor((today-new Date(s.dueDate))/86400000)) : 0;
                return [`${s.fname} ${s.lname}`, s.phone, batchName(s.batchId), `₹${s.netFee-s.paidAmt}`, s.feeStatus, s.dueDate||'—', daysOD];
            });
            html = tbl(['Student','Phone','Batch','Balance Due','Status','Due Date','Days Overdue'],
                students.map(s => {
                    const bal = s.netFee-s.paidAmt;
                    const daysOD = s.dueDate ? Math.max(0, Math.floor((today-new Date(s.dueDate))/86400000)) : 0;
                    return [`${s.fname} ${s.lname}`, s.phone, batchName(s.batchId),
                        `<strong style="color:var(--ro)">₹${bal}</strong>`,
                        feeTag(s.feeStatus), s.dueDate||'—',
                        daysOD>0?`<span style="color:var(--ro);font-weight:700">${daysOD}d</span>`:'0d'];
                }), ['','','',fmt(totalBal),'','','']);
            metaTxt = `${students.length} students · ₹${totalBal.toLocaleString('en-IN')} outstanding`;
        }

        else if (_rptType === 'batch') {
            const blist = batch ? DB.batches.filter(b=>b.id==batch) : DB.batches;
            _rptData = blist.map(b => {
                const stus = DB.students.filter(s=>s.batchId==b.id);
                const rev = stus.reduce((a,s)=>a+s.paidAmt,0);
                const outstanding = stus.reduce((a,s)=>a+(s.netFee-s.paidAmt),0);
                const paid = stus.filter(s=>s.feeStatus==='paid').length;
                const overdue = stus.filter(s=>s.feeStatus==='overdue').length;
                return [b.name, `${b.startTime}–${b.endTime}`, stus.length, paid, overdue,
                    `₹${rev}`, `₹${outstanding}`, `${b.occupied}/${b.total}`];
            });
            const totalRev = DB.students.reduce((a,s)=>a+s.paidAmt,0);
            html = tbl(['Batch','Timing','Students','Paid','Overdue','Revenue Collected','Outstanding','Seats'],
                blist.map(b => {
                    const stus = DB.students.filter(s=>s.batchId==b.id);
                    const rev = stus.reduce((a,s)=>a+s.paidAmt,0);
                    const outstanding = stus.reduce((a,s)=>a+(s.netFee-s.paidAmt),0);
                    const paid = stus.filter(s=>s.feeStatus==='paid').length;
                    const overdue = stus.filter(s=>s.feeStatus==='overdue').length;
                    const pct = stus.length ? Math.round(paid/stus.length*100) : 0;
                    return [b.name, `${b.startTime}–${b.endTime}`, stus.length,
                        `<span style="color:var(--em);font-weight:700">${paid}</span>`,
                        overdue>0?`<span style="color:var(--ro);font-weight:700">${overdue}</span>`:'0',
                        fmt(rev), outstanding>0?`<span style="color:var(--or)">₹${outstanding}</span>`:'₹0',
                        `${b.occupied}/${b.total}`];
                }));
            metaTxt = `${blist.length} batch(es)`;
        }

        else if (_rptType === 'books') {
            let books = DB.books;
            const lowStock = books.filter(b=>b.available===0).length;
            statsHtml = `<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:14px 16px 0">
                ${statCard('Total Titles', books.length, 'var(--ac)')}
                ${statCard('Total Copies', books.reduce((a,b)=>a+b.copies,0), 'var(--gd)')}
                ${statCard('Unavailable', lowStock, 'var(--ro)')}
            </div>`;
            _rptData = books.map(b => [b.title, b.author, b.category, b.isbn||'—', b.shelf||'—', b.available, b.copies]);
            html = tbl(['Title','Author','Category','ISBN','Shelf','Available','Total'],
                books.map(b => [b.emoji+' '+b.title, b.author, b.category, b.isbn||'—', b.shelf||'—',
                    b.available===0?`<span style="color:var(--ro);font-weight:700">0</span>`:b.available, b.copies]));
            metaTxt = `${books.length} books`;
        }

        else if (_rptType === 'attendance') {
            let students = DB.students;
            if (batch) students = students.filter(s=>s.batchId==batch);
            const presentList = students.filter(s=>DB.attendance[s.id]==='present');
            const absentList  = students.filter(s=>DB.attendance[s.id]!=='present');
            statsHtml = `<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:14px 16px 0">
                ${statCard('Present', presentList.length, 'var(--em)')}
                ${statCard('Absent', absentList.length, 'var(--ro)')}
                ${statCard('Attendance %', students.length?Math.round(presentList.length/students.length*100)+'%':'—', 'var(--ac)')}
            </div>`;
            _rptData = students.map(s=>[`${s.fname} ${s.lname}`, batchName(s.batchId), DB.attendance[s.id]||'absent']);
            const attTag = st => st==='present'?`<span class="tag tpd">✔ Present</span>`:`<span class="tag tod">✘ Absent</span>`;
            html = tbl(['Student','Batch','Status'],
                students.map(s=>[`${s.fname} ${s.lname}`, batchName(s.batchId), attTag(DB.attendance[s.id]||'absent')]));
            metaTxt = `${students.length} students · Today`;
        }

        else if (_rptType === 'expense') {
            let expenses = DB.expenses;
            if (month) expenses = expenses.filter(e=>inMonth(e.date));
            if (cat)   expenses = expenses.filter(e=>e.category===cat);
            const total = expenses.reduce((a,e)=>a+e.amount,0);
            const byCat = {};
            expenses.forEach(e=>{ byCat[e.category]=(byCat[e.category]||0)+e.amount; });
            const topCat = Object.entries(byCat).sort((a,b)=>b[1]-a[1])[0];
            statsHtml = `<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:14px 16px 0">
                ${statCard('Total Expenses', fmt(total), 'var(--ro)')}
                ${statCard('# Entries', expenses.length, 'var(--or)')}
                ${statCard('Top Category', topCat?topCat[0]:'—', 'var(--vi)')}
            </div>`;
            _rptData = expenses.map(e=>[e.name, e.category, `₹${e.amount}`, e.date, e.notes||'']);
            html = tbl(['Name','Category','Amount','Date','Notes'],
                expenses.map(e=>[e.emoji+' '+e.name, e.category, fmt(e.amount), e.date, e.notes||'—']),
                ['TOTAL','',fmt(total),'','']);
            metaTxt = `${expenses.length} entries`;
        }

        else if (_rptType === 'student') {
            const roster = document.getElementById('flt-roster')?.value || 'active';
            let students;
            if (roster === 'archived') {
                let archRes = {};
                try { archRes = await apiGet('get_archived_students'); } catch(e) { archRes = {}; }
                students = (archRes.students || []).map(s => ({
                    id: s.id, fname: s.fname, lname: s.lname, phone: s.phone,
                    batchId: s.batch_id, seatType: s.seat_type, seat: s.seat,
                    netFee: +s.net_fee, paidAmt: +s.paid_amt, feeStatus: s.fee_status,
                    course: s.course, joinDate: s.join_date,
                    leaveDate: s.leave_date || s.archived_at || null, leaveReason: s.leave_reason || '',
                }));
            } else {
                students = DB.students;
            }
            if (batch)  students = students.filter(s => s.batchId == batch);
            if (status) students = students.filter(s => s.feeStatus === status);
            const fmtD = d => d ? new Date(d).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}) : '—';
            const rosterStatus = s => {
                if (roster === 'archived') return s.leaveReason ? 'Left' : 'Archived';
                return 'Active';
            };
            _rptData = students.map(s => [
                s.id, `${s.fname} ${s.lname}`, s.phone,
                batchName(s.batchId), s.seat||'—', (s.seatType||'').toUpperCase(),
                s.course, s.feeStatus, rosterStatus(s), s.joinDate||'—', s.leaveDate||'—', s.leaveReason||''
            ]);
            html = tbl(
                ['ID','Name','Phone','Batch','Seat','Type','Course','Fee Status','Status','Join Date','Left/Archived On','Leave Reason'],
                students.map(s => [
                    s.id, `${s.fname} ${s.lname}`, s.phone,
                    batchName(s.batchId), s.seat||'—', (s.seatType||'').toUpperCase(), s.course,
                    feeTag(s.feeStatus),
                    s.leaveDate
                        ? `<span style="color:var(--ro);font-weight:600">${rosterStatus(s)}</span>`
                        : '<span style="color:var(--ac);font-size:10px">Active</span>',
                    fmtD(s.joinDate),
                    s.leaveDate ? fmtD(s.leaveDate) : '—',
                    s.leaveReason || '—'
                ])
            );
            metaTxt = `${students.length} students (${roster === 'archived' ? 'Archived' : 'Active'})`;
        }

        document.getElementById('rptMeta').textContent = metaTxt;
        const statsWrap = document.getElementById('rptStatsWrap');
        if (statsWrap) statsWrap.innerHTML = statsHtml;
        document.getElementById('rptBody').innerHTML = html;
        toast('Report generated!', 'ok');
    }

    // ── MONTHLY DRILL-DOWN ────────────────────────────────────────────────
    async function drillDownMonth(ym) {
        const body   = document.getElementById('rptBody');
        const title  = document.getElementById('rptTitle');
        const meta   = document.getElementById('rptMeta');
        const statsW = document.getElementById('rptStatsWrap');
        body.innerHTML = `<div style="text-align:center;padding:40px;color:var(--tx3)">
            <span class="mi" style="font-size:36px;display:block;margin-bottom:10px;color:var(--ac)">hourglass_top</span>
            Loading detail for ${ym}…</div>`;
        try {
            const res = await apiGet('get_monthly_detail', { month: ym });

            // API returned an error JSON
            if (res.error) {
                body.innerHTML = `<div style="text-align:center;padding:28px;color:var(--ro)">
                    <span class="mi" style="font-size:28px;display:block;margin-bottom:8px">error</span>
                    <strong>Server error:</strong> ${res.error}
                    <div style="margin-top:12px"><button class="btn bg" onclick="applyRptFilters()" style="font-size:11px"><span class="mi sm">arrow_back</span> Back</button></div>
                </div>`;
                return;
            }
            const [y,mo] = ym.split('-');
            const label = new Date(+y,+mo-1).toLocaleString('en-IN',{month:'long',year:'numeric'});
            if (title) title.textContent = `📅 ${label} — Detailed Breakdown`;
            if (meta)  meta.textContent  = `${res.invoices.length} invoice(s) · ${res.expenses.length} expense(s)`;

            const pft = +res.net_profit;
            if (statsW) statsW.innerHTML = `<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;padding:14px 16px 0">
                <div class="sc" style="margin-bottom:0"><div class="s-lb">Revenue Collected</div><div class="s-vl" style="color:var(--em)">₹${(+res.total_revenue).toLocaleString('en-IN')}</div></div>
                <div class="sc" style="margin-bottom:0"><div class="s-lb">Total Expenses</div><div class="s-vl" style="color:var(--ro)">₹${(+res.total_expenses).toLocaleString('en-IN')}</div></div>
                <div class="sc" style="margin-bottom:0"><div class="s-lb">Net Profit</div><div class="s-vl" style="color:${pft>=0?'var(--ac)':'var(--ro)'}">₹${Math.abs(pft).toLocaleString('en-IN')} ${pft<0?'▼':'▲'}</div></div>
                <div class="sc" style="margin-bottom:0"><div class="s-lb">Invoices</div><div class="s-vl">${res.invoices.length}</div></div>
            </div>`;

            const fmtD  = d => d ? new Date(d).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}) : '—';
            const fmt2  = v => `₹${(+v||0).toLocaleString('en-IN')}`;
            const ftag  = st => { const m={paid:'tpd',pending:'tpn',partial:'tpart',overdue:'tod'}; return `<span class="tag ${m[st]||'tac'}">${st}</span>`; };
            const thS   = 'padding:8px 12px;text-align:left;background:var(--sf2);color:var(--tx3);font-size:9px;text-transform:uppercase;font-family:var(--fm);border-bottom:1px solid var(--br);white-space:nowrap';

            // ── Invoice table ──────────────────────────────────────────────
            const invTotalPaid = res.invoices.reduce((a,i) => a+(+i.paid_amt||0), 0);
            const invRows = res.invoices.map((inv,i) => {
                const name     = `${inv.fname||''} ${inv.lname||''}`.trim() || inv.student_id;
                const totalDisc = (+inv.discount||0) + (+inv.payment_discount||0);
                return `<tr style="border-bottom:1px solid var(--br);background:${i%2?'var(--sf2)':'var(--sf)'}">
                    <td style="padding:8px 12px;font-size:10px;color:var(--tx3);font-family:var(--fm)">${inv.id}</td>
                    <td style="padding:8px 12px;font-size:12px;font-weight:600">${name}</td>
                    <td style="padding:8px 12px;font-size:11px;color:var(--tx3)">${inv.batch_name||'—'}</td>
                    <td style="padding:8px 12px;font-size:11px">${inv.type}</td>
                    <td style="padding:8px 12px;font-size:12px;font-weight:700;color:var(--em)">${fmt2(inv.paid_amt)}</td>
                    <td style="padding:8px 12px;font-size:12px">${fmt2(inv.net_fee)}</td>
                    <td style="padding:8px 12px;font-size:11px">${totalDisc>0?`<span class="tag tor" style="font-size:9px">-₹${totalDisc.toLocaleString('en-IN')}</span>`:'—'}</td>
                    <td style="padding:8px 12px;font-size:11px;color:var(--ac)">${fmtD(inv.paid_date)}</td>
                    <td style="padding:8px 12px;font-size:11px;font-family:var(--fm)">${inv.mode||'—'}</td>
                    <td style="padding:8px 12px">${ftag(inv.status)}</td>
                    <td style="padding:8px 12px;font-size:11px;color:var(--tx3);max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${(inv.remarks||'').replace(/"/g,'&quot;')}">${inv.remarks||'—'}</td>
                </tr>`;
            }).join('');

            const invSection = `
                <div style="font-size:13px;font-weight:700;color:var(--tx);padding:16px 0 8px;display:flex;align-items:center;gap:8px">
                    <span class="mi" style="color:var(--em)">payments</span> Fee Invoices
                    <span style="font-size:11px;color:var(--tx3);font-weight:400">${res.invoices.length} entries</span>
                </div>
                <div class="tw"><table style="width:100%;border-collapse:collapse">
                    <thead><tr>${['Invoice #','Student','Batch','Type','Paid','Net Fee','Discount','Paid On','Mode','Status','Remarks'].map(c=>`<th style="${thS}">${c}</th>`).join('')}</tr></thead>
                    <tfoot><tr style="background:var(--sf3);font-weight:700">
                        <td colspan="4" style="padding:8px 12px;font-size:12px;border-top:2px solid var(--br)">TOTAL</td>
                        <td style="padding:8px 12px;font-size:12px;border-top:2px solid var(--br);color:var(--em)">${fmt2(invTotalPaid)}</td>
                        <td colspan="6" style="border-top:2px solid var(--br)"></td>
                    </tr></tfoot>
                    <tbody>${invRows||`<tr><td colspan="11" style="text-align:center;padding:18px;color:var(--tx3)">No invoices for this month</td></tr>`}</tbody>
                </table></div>`;

            // ── Expense table ──────────────────────────────────────────────
            const byCat = {};
            res.expenses.forEach(e => { byCat[e.category] = (byCat[e.category]||0) + (+e.amount); });
            const totalExpAmt = Object.values(byCat).reduce((a,b)=>a+b,0);

            // Colour palette for bars — cycles if more than 8 categories
            const BAR_COLORS = ['#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#ec4899','#84cc16'];

            const catHtml = Object.entries(byCat).sort((a,b)=>b[1]-a[1]).map(([cat,amt],ci) => {
                const pct = totalExpAmt > 0 ? Math.round(amt/totalExpAmt*100) : 0;
                const clr = BAR_COLORS[ci % BAR_COLORS.length];
                return `<div style="margin-bottom:10px">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:3px">
                        <span style="font-size:11px;font-weight:600;color:var(--tx2)">${cat}</span>
                        <span style="font-size:10px;color:var(--tx3)">${pct}%</span>
                    </div>
                    <div style="height:6px;background:var(--sf3);border-radius:3px;overflow:hidden;margin-bottom:2px">
                        <div class="cat-bar-fill" style="width:${pct}%;height:100%;background:${clr};border-radius:3px;transition:width .4s ease"></div>
                    </div>
                    <div style="text-align:right;font-size:10px;font-weight:700;color:var(--ro)">₹${amt.toLocaleString('en-IN')}</div>
                </div>`;
            }).join('');

            const expRows = res.expenses.map((e,i) =>
                `<tr style="border-bottom:1px solid var(--br);background:${i%2?'var(--sf2)':'var(--sf)'}">
                    <td style="padding:8px 12px;font-size:11px;color:var(--tx3);font-family:var(--fm)">${e.id}</td>
                    <td style="padding:8px 12px;font-size:12px;font-weight:600">${e.emoji||'💸'} ${e.name}</td>
                    <td style="padding:8px 12px"><span class="tag tor" style="font-size:10px">${e.category}</span></td>
                    <td style="padding:8px 12px;font-size:12px;font-weight:700;color:var(--ro)">₹${(+e.amount).toLocaleString('en-IN')}</td>
                    <td style="padding:8px 12px;font-size:11px">${fmtD(e.expense_date)}</td>
                    <td style="padding:8px 12px;font-size:11px;color:var(--tx3)">${e.notes||'—'}</td>
                </tr>`).join('');

            const expSection = `
                <div style="font-size:13px;font-weight:700;color:var(--tx);padding:16px 0 8px;display:flex;align-items:center;gap:8px;margin-top:8px">
                    <span class="mi" style="color:var(--ro)">account_balance_wallet</span> Expenses
                    <span style="font-size:11px;color:var(--tx3);font-weight:400">${res.expenses.length} entries</span>
                </div>
                <div style="display:grid;grid-template-columns:1fr 260px;gap:14px;align-items:start">
                    <div class="tw"><table style="width:100%;border-collapse:collapse">
                        <thead><tr>${['#','Name','Category','Amount','Date','Notes'].map(c=>`<th style="${thS}">${c}</th>`).join('')}</tr></thead>
                        <tfoot><tr style="background:var(--sf3);font-weight:700">
                            <td colspan="3" style="padding:8px 12px;border-top:2px solid var(--br)">TOTAL</td>
                            <td style="padding:8px 12px;border-top:2px solid var(--br);color:var(--ro)">${fmt2(res.total_expenses)}</td>
                            <td colspan="2" style="border-top:2px solid var(--br)"></td>
                        </tr></tfoot>
                        <tbody>${expRows||`<tr><td colspan="6" style="text-align:center;padding:18px;color:var(--tx3)">No expenses this month</td></tr>`}</tbody>
                    </table></div>
                    <div style="background:var(--sf2);border:1px solid var(--br);border-radius:var(--r);padding:14px;position:sticky;top:10px">
                        <div style="font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.8px;margin-bottom:12px;font-family:var(--fm)">Expense Breakdown</div>
                        ${catHtml||'<div style="color:var(--tx3);font-size:12px">No expenses</div>'}
                        <div style="display:flex;justify-content:space-between;padding:8px 0 0;font-size:12px;font-weight:700;border-top:1px solid var(--br);margin-top:4px">
                            <span>Total</span><span style="color:var(--ro)">${fmt2(res.total_expenses)}</span>
                        </div>
                    </div>
                </div>`;

            body.innerHTML = invSection + expSection +
                `<div style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap">
                    <button class="btn bg" onclick="applyRptFilters()" style="font-size:11px"><span class="mi sm">arrow_back</span> Back to Summary</button>
                    <button class="btn bg" onclick="exportDrillCSV('${ym}')" style="font-size:11px"><span class="mi sm">download</span> Export CSV</button>
                    <button class="btn bg" onclick="printDrillDown('${ym}')" style="font-size:11px"><span class="mi sm">print</span> Print</button>
                </div>`;

            window._drillData = res;
        } catch(e) {
            body.innerHTML = `<div style="text-align:center;padding:28px;color:var(--ro)">
                <span class="mi" style="font-size:28px;display:block;margin-bottom:8px">error</span>
                Failed to load: ${e.message}</div>`;
        }
    }

    function exportDrillCSV(ym) {
        const res = window._drillData;
        if (!res) return toast('No data loaded', 'wn');
        const invRows = [
            ['Invoice #','Student','Batch','Type','Paid Amt','Net Fee','Discount','Paid On','Mode','Status','Remarks'],
            ...(res.invoices||[]).map(i => [
                i.id, `${i.fname||''} ${i.lname||''}`.trim(), i.batch_name||'',
                i.type, i.paid_amt, i.net_fee,
                (+i.discount||0)+(+i.payment_discount||0),
                i.paid_date||'', i.mode||'', i.status, i.remarks||''
            ]),
            [''],
            ['EXPENSES'],
            ['ID','Name','Category','Amount','Date','Notes'],
            ...(res.expenses||[]).map(e => [e.id, e.name, e.category, e.amount, e.expense_date, e.notes||''])
        ];
        const csv = invRows.map(r => r.map(c => `"${String(c??'').replace(/"/g,'""')}"`).join(',')).join('\n');
        const a = Object.assign(document.createElement('a'), {
            href: URL.createObjectURL(new Blob(['\uFEFF'+csv], {type:'text/csv;charset=utf-8;'})),
            download: `Monthly_Detail_${ym}.csv`
        });
        a.click();
        toast('CSV exported!', 'ok');
    }

    // ── PRINT HELPERS ─────────────────────────────────────────────────────

    function _printBase() {
        // Shared CSS for all print windows
        return `
        <style>
            *{box-sizing:border-box;margin:0;padding:0}
            body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#1e293b;background:#fff;padding:28px 32px;font-size:12px}
            .prh{display:flex;align-items:center;justify-content:space-between;border-bottom:2px solid #1e293b;padding-bottom:12px;margin-bottom:18px}
            .prh-left{display:flex;align-items:center;gap:12px}
            .prh-logo{width:38px;height:38px;border-radius:8px;background:#3b82f6;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:16px;flex-shrink:0}
            .prh-title{font-size:18px;font-weight:700;color:#1e293b}
            .prh-sub{font-size:11px;color:#64748b;margin-top:2px}
            .prh-right{text-align:right;font-size:10px;color:#64748b;line-height:1.6}
            .stats{display:grid;gap:10px;margin-bottom:18px}
            .stat{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px}
            .stat-lb{font-size:9px;color:#64748b;text-transform:uppercase;letter-spacing:.6px;font-weight:600;margin-bottom:3px}
            .stat-vl{font-size:20px;font-weight:700;color:#1e293b}
            table{width:100%;border-collapse:collapse;margin-bottom:18px;font-size:11px}
            thead th{background:#f1f5f9;color:#475569;font-size:9px;text-transform:uppercase;letter-spacing:.5px;padding:7px 9px;text-align:left;border:1px solid #e2e8f0;font-weight:600}
            tbody td{padding:6px 9px;border:1px solid #e2e8f0;vertical-align:top}
            tbody tr:nth-child(even){background:#f8fafc}
            tfoot td{padding:7px 9px;border:1px solid #cbd5e1;background:#f1f5f9;font-weight:700;font-size:11px}
            .tag{display:inline-block;padding:1px 6px;border-radius:4px;font-size:9px;font-weight:600;text-transform:capitalize}
            .tag-paid{background:#dcfce7;color:#166534}
            .tag-partial{background:#fef9c3;color:#854d0e}
            .tag-pending{background:#fee2e2;color:#991b1b}
            .tag-overdue{background:#fce7f3;color:#9d174d}
            .section-title{font-size:13px;font-weight:700;color:#1e293b;margin:18px 0 8px;display:flex;align-items:center;gap:6px;border-bottom:1px solid #e2e8f0;padding-bottom:6px}
            .cat-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:18px}
            .cat-item{padding:8px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px}
            .cat-name{font-size:10px;font-weight:600;color:#374151;margin-bottom:4px;display:flex;justify-content:space-between}
            .cat-bar-bg{height:5px;background:#e2e8f0;border-radius:3px;overflow:hidden}
            .cat-bar-fill{height:100%;border-radius:3px;-webkit-print-color-adjust:exact;print-color-adjust:exact}
            .footer{margin-top:24px;padding-top:10px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;font-size:9px;color:#94a3b8}
            @media print{
                body{padding:14px 18px}
                @page{margin:10mm 12mm;size:A4 portrait}
            }
        </style>`;
    }

    function _printHeader(reportTitle, subText) {
        const lib   = DB.settings?.name || 'Library';
        const init  = lib.charAt(0).toUpperCase();
        const logoEl = document.getElementById('main-logo');
        const logoSrc = logoEl?.src || '';
        const logoHtml = logoSrc && !logoSrc.endsWith('undefined')
            ? `<img src="${logoSrc}" style="width:38px;height:38px;border-radius:8px;object-fit:contain">`
            : `<div class="prh-logo">${init}</div>`;
        const now = new Date().toLocaleDateString('en-IN',{day:'numeric',month:'long',year:'numeric'});
        const time = new Date().toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'});
        return `
        <div class="prh">
            <div class="prh-left">
                ${logoHtml}
                <div>
                    <div class="prh-title">${lib}</div>
                    <div class="prh-sub">${reportTitle}</div>
                </div>
            </div>
            <div class="prh-right">
                <div><strong>Generated:</strong> ${now}, ${time}</div>
                ${subText ? `<div>${subText}</div>` : ''}
                <div style="margin-top:4px;font-size:9px;color:#cbd5e1">optms.co.in</div>
            </div>
        </div>`;
    }

    function _printFooter() {
        const lib = DB.settings?.name || 'Library';
        return `<div class="footer"><span>${lib} — Powered by OPTMS</span><span>Page <span class="pn"></span></span></div>`;
    }

    function _feeTagHtml(st) {
        const m = {paid:'tag-paid',pending:'tag-pending',partial:'tag-partial',overdue:'tag-overdue'};
        return `<span class="tag ${m[st]||''}">${st}</span>`;
    }

    // ── Print summary report (fee / monthly / student / batch / outstanding / expense) ──
    function printReport() {
        if (!_rptType) return toast('Generate a report first', 'wn');
        const titleEl = document.getElementById('rptTitle');
        const metaEl  = document.getElementById('rptMeta');
        const statsEl = document.getElementById('rptStatsWrap');
        const bodyEl  = document.getElementById('rptBody');
        if (!bodyEl?.innerHTML?.trim()) return toast('No report content to print', 'wn');

        const reportTitle = titleEl?.textContent || _rptType;
        const subText     = metaEl?.textContent  || '';

        // Build stats HTML for print (strip interactive elements)
        const statsClone = statsEl?.cloneNode(true);
        if (statsClone) {
            statsClone.querySelectorAll('button,[onclick]').forEach(el => el.remove());
        }

        // Build body clone — strip buttons, keep tables
        const bodyClone = bodyEl.cloneNode(true);
        bodyClone.querySelectorAll('button,.btn,[onclick]').forEach(el => el.remove());
        // Replace inline color vars with concrete values for print
        bodyClone.querySelectorAll('[style]').forEach(el => {
            el.style.color    = el.style.color    || '';
            el.style.fontSize = el.style.fontSize || '';
        });

        const w = window.open('', '_blank', 'width=900,height=700');
        w.document.write(`<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>${reportTitle} — ${DB.settings?.name||'Library'}</title>${_printBase()}</head><body>`);
        w.document.write(_printHeader(reportTitle, subText));
        if (statsClone) w.document.write(`<div class="stats" style="grid-template-columns:repeat(auto-fit,minmax(140px,1fr))">${statsClone.innerHTML}</div>`);
        w.document.write(bodyClone.outerHTML);
        w.document.write(_printFooter());
        w.document.write(`<script>window.onload=function(){window.print();}<\/script></body></html>`);
        w.document.close();
    }

    // ── Print monthly drill-down (invoices + expense % bars + expense table) ──
    function printDrillDown(ym) {
        const res = window._drillData;
        if (!res) return toast('Load the drill-down first', 'wn');

        const [y,mo] = ym.split('-');
        const label  = new Date(+y,+mo-1).toLocaleString('en-IN',{month:'long',year:'numeric'});
        const fmtD   = d => d ? new Date(d).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}) : '—';
        const fmt2   = v => `₹${(+v||0).toLocaleString('en-IN')}`;
        const pft    = +res.net_profit;

        // ── Stat row ──
        const statsHtml = `
        <div class="stats" style="grid-template-columns:repeat(4,1fr);margin-bottom:18px">
            <div class="stat"><div class="stat-lb">Revenue Collected</div><div class="stat-vl" style="color:#10b981">${fmt2(res.total_revenue)}</div></div>
            <div class="stat"><div class="stat-lb">Total Expenses</div><div class="stat-vl" style="color:#ef4444">${fmt2(res.total_expenses)}</div></div>
            <div class="stat"><div class="stat-lb">Net Profit</div><div class="stat-vl" style="color:${pft>=0?'#10b981':'#ef4444'}">${fmt2(Math.abs(pft))} ${pft<0?'▼':'▲'}</div></div>
            <div class="stat"><div class="stat-lb">Invoices</div><div class="stat-vl">${res.invoices.length}</div></div>
        </div>`;

        // ── Invoice table ──
        const invTotal = res.invoices.reduce((a,i)=>a+(+i.paid_amt||0),0);
        const invRows  = res.invoices.map((inv,i) => {
            const nm       = `${inv.fname||''} ${inv.lname||''}`.trim()||inv.student_id;
            const totalDisc = (+inv.discount||0)+(+inv.payment_discount||0);
            return `<tr>
                <td style="color:#64748b">${inv.id}</td>
                <td><strong>${nm}</strong></td>
                <td>${inv.batch_name||'—'}</td>
                <td>${inv.type}</td>
                <td style="color:#10b981;font-weight:700">${fmt2(inv.paid_amt)}</td>
                <td>${fmt2(inv.net_fee)}</td>
                <td>${totalDisc>0?fmt2(totalDisc):'—'}</td>
                <td>${fmtD(inv.paid_date)}</td>
                <td>${inv.mode||'—'}</td>
                <td>${_feeTagHtml(inv.status)}</td>
                <td style="color:#64748b;font-size:10px">${inv.remarks||'—'}</td>
            </tr>`;
        }).join('');

        const invTable = `
        <div class="section-title">💳 Fee Invoices <span style="font-size:11px;font-weight:400;color:#64748b">${res.invoices.length} entries</span></div>
        <table>
            <thead><tr>${['Invoice #','Student','Batch','Type','Paid','Net Fee','Discount','Paid On','Mode','Status','Remarks'].map(c=>`<th>${c}</th>`).join('')}</tr></thead>
            <tfoot><tr><td colspan="4">TOTAL</td><td style="color:#10b981">${fmt2(invTotal)}</td><td colspan="6"></td></tr></tfoot>
            <tbody>${invRows||'<tr><td colspan="11" style="text-align:center;padding:14px;color:#94a3b8">No invoices</td></tr>'}</tbody>
        </table>`;

        // ── Category % bars ──
        const BAR_COLORS = ['#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#ec4899','#84cc16'];
        const byCat      = {};
        res.expenses.forEach(e => { byCat[e.category||'Other'] = (byCat[e.category||'Other']||0)+(+e.amount); });
        const totalExpAmt = Object.values(byCat).reduce((a,b)=>a+b,0);
        const catBars    = Object.entries(byCat).sort((a,b)=>b[1]-a[1]).map(([cat,amt],ci)=>{
            const pct = totalExpAmt > 0 ? Math.round(amt/totalExpAmt*100) : 0;
            const clr = BAR_COLORS[ci % BAR_COLORS.length];
            return `<div class="cat-item">
                <div class="cat-name"><span>${cat}</span><span style="color:#ef4444">${fmt2(amt)}</span></div>
                <div class="cat-bar-bg"><div class="cat-bar-fill" style="width:${pct}%;background:${clr}"></div></div>
                <div style="text-align:right;font-size:9px;color:#94a3b8;margin-top:2px">${pct}% of total expenses</div>
            </div>`;
        }).join('');

        // ── Expense table ──
        const expTotal = res.expenses.reduce((a,e)=>a+(+e.amount||0),0);
        const expRows  = res.expenses.map(e =>
            `<tr>
                <td style="color:#64748b">${e.id}</td>
                <td><strong>${e.emoji||'💸'} ${e.name}</strong></td>
                <td>${e.category||'—'}</td>
                <td style="color:#ef4444;font-weight:700">${fmt2(e.amount)}</td>
                <td>${fmtD(e.expense_date)}</td>
                <td style="color:#64748b">${e.notes||'—'}</td>
            </tr>`
        ).join('');

        const expSection = `
        <div class="section-title" style="margin-top:24px">💸 Expenses <span style="font-size:11px;font-weight:400;color:#64748b">${res.expenses.length} entries</span></div>
        ${catBars ? `<div class="cat-grid">${catBars}</div>` : ''}
        <table>
            <thead><tr>${['#','Name','Category','Amount','Date','Notes'].map(c=>`<th>${c}</th>`).join('')}</tr></thead>
            <tfoot><tr><td colspan="3">TOTAL</td><td style="color:#ef4444">${fmt2(expTotal)}</td><td colspan="2"></td></tr></tfoot>
            <tbody>${expRows||'<tr><td colspan="6" style="text-align:center;padding:14px;color:#94a3b8">No expenses</td></tr>'}</tbody>
        </table>`;

        const w = window.open('', '_blank', 'width=960,height=750');
        w.document.write(`<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>${label} Detail — ${DB.settings?.name||'Library'}</title>${_printBase()}</head><body>`);
        w.document.write(_printHeader(`${label} — Detailed Breakdown`, `${res.invoices.length} invoices · ${res.expenses.length} expenses`));
        w.document.write(statsHtml);
        w.document.write(invTable);
        w.document.write(expSection);
        w.document.write(_printFooter());
        w.document.write(`<script>window.onload=function(){window.print();}<\/script></body></html>`);
        w.document.close();
    }

    function exportRptCSV() {
        if (!_rptData || !_rptData.length) { toast('No data to export', 'wn'); return; }
        const titles = { monthly:'Monthly_Summary', fee:'Fee_Report', outstanding:'Outstanding_Dues',
            batch:'Batch_Summary', books:'Book_Inventory', attendance:'Attendance',
            expense:'Expense_Report', student:'Student_Directory' };
        const headers = {
            monthly: ['Month','Revenue','Expenses','Profit','Invoices'],
            fee: ['Student','Batch','Base Fee','Discount','Net Fee','Paid','Balance','Status','Paid On','Due Date'],
            outstanding: ['Student','Phone','Batch','Balance','Status','Due Date','Days Overdue'],
            batch: ['Batch','Timing','Students','Paid','Overdue','Revenue','Outstanding','Seats'],
            books: ['Title','Author','Category','ISBN','Shelf','Available','Total'],
            attendance: ['Student','Batch','Status'],
            expense: ['Name','Category','Amount','Date','Notes'],
            student: ['ID','Name','Phone','Batch','Seat','Type','Course','Fee Status','Status','Join Date','Left/Archived On','Leave Reason']
        };
        const stripHtml = v => String(v).replace(/<[^>]+>/g,'').replace(/₹/g,'Rs ');
        const rows = [headers[_rptType], ..._rptData.map(r=>r.map(stripHtml))];
        const csv = rows.map(r=>r.map(c=>`"${(c+'').replace(/"/g,'""')}"`).join(',')).join('\n');
        const blob = new Blob(['\uFEFF'+csv], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a'); a.href = URL.createObjectURL(blob);
        a.download = `${titles[_rptType]}_${new Date().toISOString().slice(0,10)}.csv`;
        a.click(); toast('CSV downloaded!', 'ok');
    }

    // legacy stub kept for any old calls
    function genReport(type) { openReport(type); }

    // ═══ WHATSAPP ═══
    const WA_TEMPLATES={
        welcome:(s,b)=>`🎉 *Welcome to ${DB.settings.name}!*\n\nDear *${s.fname} ${s.lname}*,\n\nWe're delighted to have you! 🎓\n\n📋 *Your Details:*\n• Student ID: ${s.id}\n• Batch: ${b?.name||'—'} (${b?fmtT(b.startTime)+' – '+fmtT(b.endTime):''})\n• Seat: ${s.seat||'To be assigned'} (${s.seatType.toUpperCase()})\n• Net Monthly Fee: ₹${s.netFee}${s.baseFee>s.netFee?`\n• 🎁 Discount Applied: ₹${s.baseFee-s.netFee} (${s.discount?.reason||''})`:''}\n\n🏫 ${DB.settings.name}\n📍 ${DB.settings.addr}\n📞 ${DB.settings.phone}\n\nBest wishes for your studies! 📚`,
        fee_due:(s,b)=>`⏰ *Fee Payment Reminder*\n\nDear *${s.fname} ${s.lname}*,\n\nYour monthly fee is due.\n\n💰 *Fee Details:*\n• Net Fee: ₹${s.netFee}${s.baseFee>s.netFee?`\n• 🎁 Discount: ₹${s.baseFee-s.netFee} (${s.discount?.reason||''})`:''}\n• Amount Due: ₹${s.netFee-s.paidAmt}\n• Due Date: ${fmtDate(s.dueDate)}\n• Batch: ${b?.name||'—'}\n\nPlease pay to avoid late charges.\n\n📞 ${DB.settings.phone}`,
        fee_overdue:(s,b)=>`🚨 *URGENT: Fee Overdue*\n\nDear *${s.fname} ${s.lname}*,\n\nYour fee is *OVERDUE* since ${fmtDate(s.dueDate)}. Your seat may be de-allocated.\n\n⚠️ *Details:*\n• Net Fee: ₹${s.netFee}\n• Overdue Amount: ₹${s.netFee-s.paidAmt}\n• Late Fine: ₹${DB.settings.fine}/day (accumulating)\n• Batch: ${b?.name||'—'} · Seat: ${s.seat||'—'}\n\n❗ Clear *immediately* to retain your seat.\n\n📞 ${DB.settings.phone}\n🏫 ${DB.settings.name}`,
        partial_payment:(s,b)=>`💳 *Partial Payment Received*\n\nDear *${s.fname} ${s.lname}*,\n\nThank you for your partial payment!\n\n📊 *Payment Summary:*\n• Net Fee: ₹${s.netFee}\n• Amount Paid: ₹${s.paidAmt}\n• *Balance Due: ₹${s.netFee-s.paidAmt}*\n• Due Date: ${fmtDate(s.dueDate)}\n\nPlease pay ₹${s.netFee-s.paidAmt} at the earliest.\n\n📞 ${DB.settings.phone}`,
        fee_receipt:(s,b,inv)=>`✅ *Payment Receipt*\n\nDear *${s.fname} ${s.lname}*,\n\nFee payment confirmed! 🙏\n\n🧾 *Receipt:*\n• Receipt No: ${inv?.id||'—'}\n• Amount Paid: ₹${s.paidAmt}\n• Net Fee: ₹${s.netFee}${s.baseFee>s.netFee?`\n• 🎁 Discount: ₹${s.baseFee-s.netFee}`:''}\n• Date: ${fmtDate(s.paidOn)}\n• Batch: ${b?.name||'—'}\n\n✅ *Fee FULLY PAID*\n\n📞 ${DB.settings.phone}`,
        discount_applied:(s,b)=>`🎁 *Discount Applied to Your Fee*\n\nDear *${s.fname} ${s.lname}*,\n\nA discount has been applied to your fee account.\n\n💰 *Updated Fee Structure:*\n• Original Fee: ₹${s.baseFee}\n• Discount: -₹${s.baseFee-s.netFee} (${s.discount?.reason||'Special Discount'})\n• *Net Fee: ₹${s.netFee}/month*\n• Batch: ${b?.name||'—'}\n\nThank you for being a valued student! 🌟\n\n📞 ${DB.settings.phone}`,
        book_due:(s,b,tx)=>`📚 *Book Return Reminder*\n\nDear *${s.fname} ${s.lname}*,\n\n• Book: ${tx?.bookTitle||'Borrowed book'}\n• Due: ${tx?.dueDate||'—'}\n• Fine: ₹${DB.settings.fine}/day if late\n\nPlease return on time!\n\n📞 ${DB.settings.phone}`,
        book_overdue:(s,b,tx)=>`⚠️ *Book Overdue – Fine Accruing*\n\nDear *${s.fname} ${s.lname}*,\n\n• Book: ${tx?.bookTitle||'—'}\n• Due: ${tx?.dueDate||'—'}\n• Fine: ₹${tx?.fine||0} (₹${DB.settings.fine}/day)\n\nReturn *immediately* to stop fines.\n\n📞 ${DB.settings.phone}`,
        seat_allotted:(s,b)=>`🪑 *Seat Allotment Confirmed*\n\nDear *${s.fname} ${s.lname}*,\n\n• Seat: ${s.seat||'—'}\n• Batch: ${b?.name||'—'} (${b?fmtT(b.startTime)+' – '+fmtT(b.endTime):''})\n• Type: ${s.seatType.toUpperCase()}\n\nCarry your ID card while visiting.\n\n📞 ${DB.settings.phone}`,
        holiday:(s)=>`📅 *Holiday Notice*\n\nDear *${s.fname} ${s.lname}*,\n\nThe library will be *CLOSED* on the upcoming holiday. Normal operations resume next day.\n\n📞 ${DB.settings.phone}\n🏫 ${DB.settings.name}`,
        custom:(s)=>`Dear *${s.fname} ${s.lname}*,\n\n[Your message here]\n\n🏫 ${DB.settings.name}\n📞 ${DB.settings.phone}`
    };

    function renderWA(){
        const templates=[
            {key:'welcome',ic:'🎉',lb:'Welcome',ds:'Enrollment confirmation'},
            {key:'fee_due',ic:'<span class="mi lg" style="color:#92400e">payments</span>',lb:'Fee Due',ds:'Gentle reminder'},
            {key:'fee_overdue',ic:'🚨',lb:'Overdue Alert',ds:'Urgent overdue'},
            {key:'partial_payment',ic:'💳',lb:'Partial Payment',ds:'Balance due notice'},
            {key:'fee_receipt',ic:'✅',lb:'Fee Receipt',ds:'Payment confirmed'},
            {key:'discount_applied',ic:'🎁',lb:'Discount Applied',ds:'Discount notification'},
            {key:'book_due',ic:'📚',lb:'Book Return Due',ds:'Return reminder'},
            {key:'book_overdue',ic:'⚠️',lb:'Book Overdue',ds:'Fine accruing alert'},
            {key:'seat_allotted',ic:'🪑',lb:'Seat Allotment',ds:'Seat confirmation'},
            {key:'holiday',ic:'📅',lb:'Holiday Notice',ds:'Library closure'},
            {key:'custom',ic:'✏️',lb:'Custom',ds:'Write your own'},
        ];
        document.getElementById('waTemplateGrid').innerHTML=templates.map(t=>`<div class="wa-tpl" data-key="${t.key}" onclick="waSelectTpl('${t.key}')"><div class="wt-ic">${t.ic}</div><div class="wt-lb">${t.lb}</div><div class="wt-ds">${t.ds}</div></div>`).join('');
        const pending=DB.students.filter(x=>x.feeStatus!=='paid').length;
        const overdue=DB.students.filter(x=>x.feeStatus==='overdue').length;
        const newStudents=DB.students.filter(s=>s.joinDate&&s.joinDate.includes('Mar')).length;
        const bookOd=DB.transactions.filter(t=>t.status==='overdue').length;
        document.getElementById('bk-welcome').textContent=newStudents;
        document.getElementById('bk-pending').textContent=pending;
        document.getElementById('bk-overdue2').textContent=overdue;
        document.getElementById('bk-bookod').textContent=bookOd;
        // populate student select
        document.getElementById('wa-stu').innerHTML='<option value="">-- Select Student --</option><option value="all">📢 All Students</option><option value="pending_all">⏳ All Pending + Partial</option><option value="overdue">🚨 All Overdue</option>'+DB.students.map(s=>`<option value="${s.id}">${s.fname} ${s.lname} (${s.feeStatus})</option>`).join('');
        renderWASendLog();
    }
    function waSelectTpl(key){
        document.querySelectorAll('.wa-tpl').forEach(t=>t.classList.remove('selected'));
        const tplEl=document.querySelector(`.wa-tpl[data-key="${key}"]`);
        if(tplEl)tplEl.classList.add('selected');
        document.getElementById('wa-tpl').value=key;
        waLoadTemplate();
    }
    function waLoadTemplate(){
        const tplKey=gv('wa-tpl');const stuId=gv('wa-stu');
        let s=DB.students[0];let b=DB.batches.find(x=>x.id===s?.batchId);
        if(stuId&&!['all','pending_all','overdue'].includes(stuId)){s=DB.students.find(x=>x.id===stuId)||s;b=DB.batches.find(x=>x.id===s.batchId);}
        if(!tplKey||tplKey==='custom'){document.getElementById('wa-msg').value='';document.getElementById('waPreview').textContent='Type your message…';return;}
        const lastInv=DB.invoices.filter(x=>x.studentId===s?.id).pop();
        const lastTx=DB.transactions.filter(t=>t.studentId===s?.id&&t.status!=='returned').pop();
        const txData=lastTx?{...lastTx,bookTitle:DB.books.find(bk=>bk.id===lastTx.bookId)?.title||'—'}:null;
        const msg=WA_TEMPLATES[tplKey]?WA_TEMPLATES[tplKey](s,b,lastInv||txData):'';
        document.getElementById('wa-msg').value=msg;waUpdatePreview();
    }
    function waUpdatePreview(){document.getElementById('waPreview').textContent=gv('wa-msg')||'Select a template…';}
    function waSend(){
        waSessionMsgCount++;
        const stuId=gv('wa-stu');const msg=gv('wa-msg');
        if(!msg)return toast('Write a message first','er');if(!stuId)return toast('Select a recipient','er');
        if(['all','pending_all','overdue'].includes(stuId)){
            const list=stuId==='all'?DB.students:stuId==='pending_all'?DB.students.filter(x=>x.feeStatus!=='paid'):DB.students.filter(x=>x.feeStatus==='overdue');
            list.forEach(s=>openWALink(s.phone,msg));
            DB.waSendLog.push({time:new Date().toLocaleTimeString(),to:`${list.length} students`,preview:msg.slice(0,40)+'…',type:'bulk'});
            toast(`WhatsApp opened for ${list.length} students!`,'wa');
        } else {
            const s=DB.students.find(x=>x.id===stuId);if(s)openWALink(s.phone,msg);
            DB.waSendLog.push({time:new Date().toLocaleTimeString(),to:s?`${s.fname} ${s.lname}`:'Unknown',preview:msg.slice(0,40)+'…',type:'single'});
            toast('WhatsApp opened!','wa');
        }
        addActivity('💬','rgba(37,211,102,.14)',`WhatsApp sent`);renderWASendLog();
    }
    function waCopy(){const msg=gv('wa-msg');if(!msg)return;navigator.clipboard?.writeText(msg).then(()=>toast('Copied!','ok')).catch(()=>toast('Select & copy manually','wn'));}
    function waSchedule(){toast('Message scheduled for 9 AM tomorrow!','ok');}
    function openWALink(phone,msg){const p=phone.replace(/\D/g,'');const full=p.length===10?'91'+p:p;window.open(`https://wa.me/${full}?text=${encodeURIComponent(msg)}`,'_blank');}
    function waSendDirect(phone,msg,name){openWALink(phone,msg);waSessionMsgCount++;DB.waSendLog.unshift({time:new Date().toLocaleTimeString(),to:name||phone,preview:msg.slice(0,40)+'…',type:'single'});renderWASendLog();}
    function waQuick(stuId,tplKey){
        const s=DB.students.find(x=>x.id===stuId);if(!s)return;
        const b=DB.batches.find(x=>x.id===s.batchId);
        const lastInv=DB.invoices.filter(x=>x.studentId===s.id).pop();
        const lastTx=DB.transactions.filter(t=>t.studentId===s.id&&t.status!=='returned').pop();
        const txData=lastTx?{...lastTx,bookTitle:DB.books.find(bk=>bk.id===lastTx.bookId)?.title||'—'}:null;
        const msg=WA_TEMPLATES[tplKey]?WA_TEMPLATES[tplKey](s,b,lastInv||txData):'Hello '+s.fname;
        document.getElementById('waSendTo').textContent=`${s.fname} ${s.lname}`;
        document.getElementById('waSendPhone').textContent=`+91 ${s.phone}`;
        document.getElementById('waSendMsg').value=msg;
        document.getElementById('waSendPreview').textContent=msg;
        document.getElementById('waOpenBtn').onclick=()=>{openWALink(s.phone,msg);DB.waSendLog.push({time:new Date().toLocaleTimeString(),to:`${s.fname} ${s.lname}`,preview:msg.slice(0,40)+'…',type:'single'});closeM('mWaSend');toast('WhatsApp opened!','wa');addActivity('💬','rgba(37,211,102,.14)',`WhatsApp → <strong>${s.fname}</strong>`);};
        openM('mWaSend');
    }
    function bulkSend(type){
        let list=[],tpl='';
        if(type==='welcome'){list=DB.students.filter(s=>s.joinDate&&s.joinDate.includes('Mar'));tpl='welcome';}
        else if(type==='pending'){list=DB.students.filter(x=>x.feeStatus!=='paid');tpl='fee_due';}
        else if(type==='overdue'){list=DB.students.filter(x=>x.feeStatus==='overdue');tpl='fee_overdue';}
        else if(type==='bookoverdue'){const txIds=DB.transactions.filter(t=>t.status==='overdue').map(t=>t.studentId);list=DB.students.filter(s=>txIds.includes(s.id));tpl='book_overdue';}
        if(!list.length){toast('No students in this category','wn');return;}
        list.forEach(s=>{const b=DB.batches.find(x=>x.id===s.batchId);const lastTx=DB.transactions.filter(t=>t.studentId===s.id&&t.status!=='returned').pop();const txData=lastTx?{...lastTx,bookTitle:DB.books.find(bk=>bk.id===lastTx.bookId)?.title||'—'}:null;const msg=WA_TEMPLATES[tpl]?WA_TEMPLATES[tpl](s,b,txData):'';openWALink(s.phone,msg);});
        DB.waSendLog.push({time:new Date().toLocaleTimeString(),to:`${list.length} students (${type})`,preview:`Bulk: ${tpl}`,type:'bulk'});
        addActivity('💬','rgba(37,211,102,.14)',`Bulk WA sent to <strong>${list.length}</strong> (${type})`);
        toast(`WhatsApp opened for ${list.length} students!`,'wa');
        if(document.getElementById('page-whatsapp').classList.contains('active'))renderWASendLog();
    }
    function waCopyModal(){const msg=gv('waSendMsg');navigator.clipboard?.writeText(msg).then(()=>toast('Copied!','ok'));}
    function renderWASendLog(){const el=document.getElementById('waSendLog');if(!el)return;el.innerHTML=DB.waSendLog.slice(-8).reverse().map(l=>`<div style="display:flex;align-items:center;gap:7px;padding:5px 8px;background:var(--sf2);border-radius:var(--r2);font-size:11px"><span style="color:var(--wa2);font-weight:600;flex-shrink:0">${l.time}</span><span style="color:var(--tx2);flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${l.to}</span><span class="tag twa" style="font-size:9px">${l.type}</span></div>`).join('')||'<div style="font-size:11px;color:var(--tx3);text-align:center;padding:10px">No messages sent yet</div>';}

    // ═══ STAFF ═══
    const PERMS=[
      {key:'students',      label:'Students',       desc:'Enroll, edit, seat & attendance',  icon:'school'},
      {key:'fees',          label:'Fees',            desc:'Payments, invoices & renewals',     icon:'payments'},
      {key:'books',         label:'Books',           desc:'Catalog, issue & return',           icon:'menu_book'},
      {key:'expenses',      label:'Expenses',        desc:'Add & view expense records',        icon:'receipt'},
      {key:'reports',       label:'Reports',         desc:'Analytics & export data',           icon:'bar_chart'},
      {key:'staff',         label:'Staff',           desc:'Add/edit staff & salary',           icon:'manage_accounts'},
      {key:'whatsapp',      label:'WhatsApp',        desc:'Messaging & bulk sends',            icon:'chat'},
      {key:'notifications', label:'Notifications',   desc:'System alerts & notices',           icon:'notifications'},
      {key:'settings',      label:'Settings',        desc:'Library config & branding',         icon:'settings'},
    ];
    const ROLE_PERMS={admin:{students:true,fees:true,books:true,expenses:true,reports:true,staff:true,whatsapp:true,notifications:true,settings:true},librarian:{students:true,fees:false,books:true,expenses:false,reports:true,staff:false,whatsapp:false,notifications:true,settings:false},accountant:{students:false,fees:true,books:false,expenses:true,reports:true,staff:false,whatsapp:false,notifications:true,settings:false},receptionist:{students:true,fees:false,books:false,expenses:false,reports:false,staff:false,whatsapp:true,notifications:true,settings:false}};

    // ── Action-level permissions ──
    const ACTION_PERMS = [
      {key:'enroll_student',    label:'Enroll Student',     desc:'Add new students',             icon:'person_add',     module:'students'},
      {key:'delete_student',    label:'Delete Student',     desc:'Remove student records',       icon:'person_remove',  module:'students'},
      {key:'alloc_seat',        label:'Allocate Seat',      desc:'Assign & change seats',        icon:'event_seat',     module:'students'},
      {key:'collect_fee',       label:'Collect Fee',        desc:'Mark payments & UPI',          icon:'payments',       module:'fees'},
      {key:'apply_discount',    label:'Apply Discount',     desc:'Give fee discounts',           icon:'redeem',         module:'fees'},
      {key:'generate_invoice',  label:'Generate Invoice',   desc:'Create new invoices',          icon:'receipt_long',   module:'fees'},
      {key:'issue_book',        label:'Issue Book',         desc:'Issue books to students',      icon:'upload',         module:'books'},
      {key:'return_book',       label:'Return Book',        desc:'Process book returns',         icon:'download',       module:'books'},
      {key:'add_book',          label:'Add Book',           desc:'Add titles to catalog',        icon:'menu_book',      module:'books'},
      {key:'add_expense',       label:'Add Expense',        desc:'Log expense records',          icon:'receipt',        module:'expenses'},
      {key:'send_whatsapp',     label:'Send WhatsApp',      desc:'Bulk & individual messages',   icon:'chat',           module:'whatsapp'},
      {key:'add_staff',         label:'Add / Edit Staff',   desc:'Manage staff accounts',        icon:'manage_accounts',module:'staff'},
      {key:'add_batch',         label:'Add / Edit Batch',   desc:'Create & modify batches',      icon:'groups',         module:'students'},
      {key:'reset_data',        label:'Reset Data',         desc:'Factory reset — dangerous',    icon:'restart_alt',    module:'settings'},
    ];

    // Default action perms per role (all true for admin, sensible defaults for others)
    const ROLE_ACTION_PERMS = {
      admin:       Object.fromEntries(ACTION_PERMS.map(a=>[a.key,true])),
      librarian:   {enroll_student:false,delete_student:false,alloc_seat:true,collect_fee:false,apply_discount:false,generate_invoice:false,issue_book:true,return_book:true,add_book:true,add_expense:false,send_whatsapp:false,add_staff:false,add_batch:false,reset_data:false},
      accountant:  {enroll_student:false,delete_student:false,alloc_seat:false,collect_fee:true,apply_discount:true,generate_invoice:true,issue_book:false,return_book:false,add_book:false,add_expense:true,send_whatsapp:false,add_staff:false,add_batch:false,reset_data:false},
      receptionist:{enroll_student:true,delete_student:false,alloc_seat:true,collect_fee:true,apply_discount:false,generate_invoice:false,issue_book:false,return_book:false,add_book:false,add_expense:false,send_whatsapp:true,add_staff:false,add_batch:false,reset_data:false},
    };
    let staffPage=1, staffPerPage=10;
    function renderStaff(){
        document.getElementById('staffCount').textContent=`${DB.staff.length} staff`;
        const staffTotal=DB.staff.length, staffPages=Math.ceil(staffTotal/staffPerPage)||1;
        staffPage=Math.min(staffPage,staffPages);
        const staffOffset=(staffPage-1)*staffPerPage;
        const staffSl=DB.staff.slice(staffOffset,staffOffset+staffPerPage);
        document.getElementById('staffTable').innerHTML=staffSl.map((sf,si)=>{const i=staffOffset+si;const pc=Object.values(sf.perms).filter(Boolean).length;
            return `<tr><td><div class="si"><div class="sav" style="background:linear-gradient(135deg,var(--ac),var(--vi))">${(sf.name||"?").split(' ').filter(Boolean).map(n=>n[0]).join('').slice(0,2).toUpperCase()||"?"}</div><div><div style="font-weight:600;font-size:12.5px">${sf.name||""}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${sf.id}</div></div></div></td>
    <td><span class="tag tac" style="text-transform:capitalize">${sf.role}</span></td><td>${sf.email}</td><td>${sf.phone}</td>
    <td><div style="display:flex;flex-direction:column;gap:4px">
      <div style="display:flex;flex-wrap:wrap;gap:3px">${PERMS.filter(p=>sf.perms[p.key]).map(p=>`<span title="Page: ${p.label}" style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;background:rgba(61,111,240,.09);border:1px solid rgba(61,111,240,.2);border-radius:6px"><span class="mi" style="font-size:12px;color:var(--ac)">${p.icon}</span></span>`).join('')}${pc===0?'<span style="font-size:10px;color:var(--tx3);font-style:italic">No pages</span>':''}</div>
      <div style="display:flex;flex-wrap:wrap;gap:3px">${ACTION_PERMS.filter(a=>(sf.actPerms||{})[a.key]).map(a=>`<span title="Action: ${a.label}" style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;background:rgba(124,58,237,.08);border:1px solid rgba(124,58,237,.2);border-radius:6px"><span class="mi" style="font-size:12px;color:var(--vi)">${a.icon}</span></span>`).join('')||'<span style="font-size:9px;color:var(--tx3);font-style:italic">No actions</span>'}${(sf.actPerms||{})['apply_discount']&&sf.role!=='admin'?`<span title="Max Discount: ${sf.discountMax>0?'₹'+sf.discountMax.toLocaleString('en-IN'):'Unlimited'}" style="display:inline-flex;align-items:center;gap:2px;padding:0 5px;height:22px;background:rgba(234,179,8,.1);border:1px solid rgba(234,179,8,.3);border-radius:6px;font-size:9px;font-weight:700;color:#854d0e">${sf.discountMax>0?`≤₹${sf.discountMax}`:'∞'}</span>`:''}</div>
    </div></td><td><span class="tag ${sf.status==='active'?'tpd':'tod'}">${sf.status==='active'?'Active':'Inactive'}</span></td>
    <td><div style="display:flex;gap:4px"><button class="btn bg" style="font-size:10px;padding:3px 7px" onclick="editStaff(${i})">✏</button>${i>0?`<button class="btn bd" style="font-size:10px;padding:3px 6px" onclick="delStaff(${i})"><span class="mi sm">close</span></button>`:''}</div></td></tr>`;
        }).join('')||'<tr><td colspan="7"><div class="empty"><div class="ei">👥</div><div class="et">No staff</div></div></td></tr>';
        document.getElementById('staffPagI').textContent=`${staffSl.length} of ${staffTotal}`;
        let staffPb='';for(let i=1;i<=staffPages;i++) staffPb+=`<div class="pb2 ${i===staffPage?'active':''}" onclick="staffPage=${i};renderStaff()">${i}</div>`;
        document.getElementById('staffPagB').innerHTML=staffPb;
    }
    function buildPermList(){
      const role=gv('sf-rl')||'librarian';
      const d=ROLE_PERMS[role];
      const da=ROLE_ACTION_PERMS[role]||{};
      const isAdmin=role==='admin';

      // helper: render one permission card (works for both module & action perms)
      function permCard(key,label,desc,icon,on,disabled,idPrefix){
        return `<label style="display:flex;align-items:center;gap:10px;padding:10px 13px;background:${on?'rgba(61,111,240,.05)':'var(--sf2)'};border:1.5px solid ${on?'rgba(61,111,240,.25)':'var(--br)'};border-radius:var(--r2);cursor:${disabled?'default':'pointer'};transition:all .18s" class="perm-card-lbl">
          <div style="width:32px;height:32px;border-radius:8px;background:${on?'rgba(61,111,240,.1)':'var(--sf3)'};display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:background .18s">
            <span class="mi sm" style="color:${on?'var(--ac)':'var(--tx3)'}">${icon}</span>
          </div>
          <div style="flex:1;min-width:0">
            <div style="font-size:12px;font-weight:700;color:${on?'var(--tx)':'var(--tx2)'}">${label}</div>
            <div style="font-size:9.5px;color:var(--tx3);line-height:1.3;margin-top:1px">${desc}</div>
          </div>
          <label class="toggle-wrap" onclick="event.stopPropagation();setTimeout(()=>refreshPermCards(),10)" style="flex-shrink:0">
            <input type="checkbox" id="${idPrefix}${key}" class="toggle-inp" ${on?'checked':''} ${disabled?'disabled':''}>
            <span class="toggle-sl"></span>
          </label>
        </label>`;
      }

      const adminBanner = `<div style="margin-top:8px;padding:7px 11px;background:rgba(61,111,240,.06);border:1px solid rgba(61,111,240,.2);border-radius:var(--r2);font-size:11px;color:var(--ac);display:flex;align-items:center;gap:6px"><span class="mi sm">verified_user</span>Admin has full access — all permissions locked.</div>`;

      // Group action perms by module for cleaner display
      const actionModules = [...new Set(ACTION_PERMS.map(a=>a.module))];

      document.getElementById('permList').innerHTML=`
        <!-- ── Section 1: Module Access ── -->
        <div style="display:flex;align-items:center;gap:8px;margin:10px 0 8px">
          <span class="mi sm" style="color:var(--ac)">grid_view</span>
          <span style="font-size:11px;font-weight:700;color:var(--tx2);text-transform:uppercase;letter-spacing:.8px;font-family:var(--fm)">Module Access</span>
          <div style="flex:1;height:1px;background:var(--br)"></div>
          <span style="font-size:9.5px;color:var(--tx3)">Show / hide full pages</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
          ${PERMS.map(p=>permCard(p.key,p.label,p.desc,p.icon,isAdmin?true:d[p.key],isAdmin,'perm-')).join('')}
        </div>
        ${isAdmin?adminBanner:''}

        <!-- ── Section 2: Action Controls ── -->
        <div style="display:flex;align-items:center;gap:8px;margin:16px 0 8px">
          <span class="mi sm" style="color:var(--vi)">tune</span>
          <span style="font-size:11px;font-weight:700;color:var(--tx2);text-transform:uppercase;letter-spacing:.8px;font-family:var(--fm)">Action Controls</span>
          <div style="flex:1;height:1px;background:var(--br)"></div>
          <span style="font-size:9.5px;color:var(--tx3)">Show / hide specific buttons</span>
        </div>
        ${actionModules.map(mod=>{
          const modActions = ACTION_PERMS.filter(a=>a.module===mod);
          const modLabel = mod.charAt(0).toUpperCase()+mod.slice(1);
          return `<div style="margin-bottom:10px">
            <div style="font-size:10px;font-weight:600;color:var(--tx3);font-family:var(--fm);text-transform:uppercase;letter-spacing:.6px;margin-bottom:6px;padding-left:2px">${modLabel}</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">
              ${modActions.map(a=>permCard(a.key,a.label,a.desc,a.icon,isAdmin?true:da[a.key],isAdmin,'act-')).join('')}
            </div>
            ${mod==='fees'?`<div id="discountMaxWrap" style="margin-top:8px;padding:10px 13px;background:var(--sf2);border:1px solid var(--br);border-radius:var(--r2);display:flex;align-items:center;gap:12px">
              <span class="mi sm" style="color:var(--vi)">redeem</span>
              <div style="flex:1">
                <div style="font-size:12px;font-weight:600;color:var(--tx)">Max Discount per Payment (₹)</div>
                <div style="font-size:9.5px;color:var(--tx3);margin-top:2px">Set to 0 for unlimited (admin only). Staff with Apply Discount permission cannot exceed this amount.</div>
              </div>
              <input id="sf-disc-max" type="number" min="0" placeholder="0 = unlimited" value="${isAdmin?0:editStaffIdx>=0?(DB.staff[editStaffIdx]?.discountMax||0):0}" style="width:120px;padding:5px 8px;border:1px solid var(--br);border-radius:var(--r2);background:var(--sf);color:var(--tx);font-size:12px" ${isAdmin?'disabled title="Admins always have unlimited discount"':''}>
            </div>`:''}
          </div>`;
        }).join('')}
        ${isAdmin?'':'<div style="padding:7px 11px;background:rgba(124,58,237,.05);border:1px solid rgba(124,58,237,.2);border-radius:var(--r2);font-size:10.5px;color:var(--vi);display:flex;align-items:center;gap:6px"><span class="mi sm">info</span>Action controls work inside pages the staff member can already access.</div>'}
      `;
    }
    function refreshPermCards(){
      function syncCard(cb){
        const card=cb?.closest('label.perm-card-lbl');
        if(!cb||!card)return;
        const on=cb.checked;
        card.style.background=on?'rgba(61,111,240,.05)':'var(--sf2)';
        card.style.borderColor=on?'rgba(61,111,240,.25)':'var(--br)';
        const ic=card.querySelector('.mi.sm');
        if(ic)ic.style.color=on?'var(--ac)':'var(--tx3)';
        const icBox=card.querySelector('div[style*="32px"]');
        if(icBox)icBox.style.background=on?'rgba(61,111,240,.1)':'var(--sf3)';
        const lbl=card.querySelector('div[style*="font-weight:700"]');
        if(lbl)lbl.style.color=on?'var(--tx)':'var(--tx2)';
      }
      PERMS.forEach(p=>syncCard(document.getElementById('perm-'+p.key)));
      ACTION_PERMS.forEach(a=>syncCard(document.getElementById('act-'+a.key)));
    }
    function setDefaultPerms(){buildPermList();}
    function editStaff(idx){
      editStaffIdx=idx;
      const sf=DB.staff[idx];
      document.getElementById('staffModalTitle').textContent='✏ Edit Staff';
      document.getElementById('staffSaveBtn').textContent='Save';
      document.getElementById('sf-nm').value=sf.name;
      document.getElementById('sf-rl').value=sf.role;
      document.getElementById('sf-em').value=sf.email;
      document.getElementById('sf-ph').value=sf.phone;
      document.getElementById('sf-un').value=sf.username;
      buildPermList();
      // Restore module perms
      PERMS.forEach(p=>{const el=document.getElementById('perm-'+p.key);if(el)el.checked=!!sf.perms[p.key];});
      // Restore action perms
      ACTION_PERMS.forEach(a=>{const el=document.getElementById('act-'+a.key);if(el)el.checked=!!(sf.actPerms||{})[a.key];});
      // Restore discount max
      const dmEl = document.getElementById('sf-disc-max'); if (dmEl) dmEl.value = sf.discountMax || 0;
      refreshPermCards();
      openM('mAddStaff');
    }
    // delStaff is defined below as an async function (API-backed with local fallback)
    // saveStaff is defined below as an async function (API-backed with local fallback)

    // ═══ NOTIFICATIONS ═══
    // ── Notifications & Reminders (built from live student, renewal and hold data) ──
    let nrTab = 'all';
    function nrSet(t){ nrTab = t; renderNotifs(); }
    function nrWA(phone, msg){
        const p = String(phone || '').replace(/\D/g, '');
        if (!p) return toast('No phone number on file', 'wn');
        window.open(`https://wa.me/${p.length === 10 ? '91' + p : p}?text=${encodeURIComponent(msg)}`, '_blank');
    }
    function nrItems(){
        const today = new Date(); today.setHours(0,0,0,0);
        const out = [];
        DB.students.forEach(s => {
            const x = renFind(s.id); if (!x) return;
            const st = x.st, b = (DB.batches || []).find(q => q.id === s.batchId);
            const title = `${s.fname} ${s.lname} — ${s.seat ? 'Seat ' + s.seat : 'No seat'} (${b ? b.name : 'No batch'})`;
            const due = st.due ? renShort(st.due) : '—';
            const msg = `Dear ${s.fname}, your library fee of ${renInr(s.netFee)} is pending. Please clear it at the earliest.`;
            const base = { id: s.id, title, phone: s.phone, msg };
            if (st.key === 'overdue')
                out.push({ ...base, tab:'overdue', tone:'red', icon:'error', tag:`Overdue · Day ${st.late}`, meta:`${renInr(s.netFee)} due since ${due} · Gate Blocked`, acts:['wa','call','renew'] });
            else if (st.key === 'grace')
                out.push({ ...base, tab:'renewals', tone:'amber', icon:'hourglass_top', tag:`Grace · Day ${st.late}`, meta:`${renInr(s.netFee)} due ${due} · Gate Locked`, acts:['remind','renew'] });
            else if (st.key === 'hold') {
                const left = Math.round((st.hold.until - today) / REN_DAY_MS);
                out.push({ ...base, tab:'holds', tone:'blue', icon:'schedule', tag: left <= 1 ? `Hold Expiring · ${left <= 0 ? 'Today' : 'Tomorrow'}` : 'Extended Hold', meta:`Held till ${renShort(st.hold.until)} · Temp gate ${st.hold.gate_access ? 'ON' : 'OFF'}`, acts:['modify','view'] });
            }
            else if (st.due) {
                const n = Math.round((st.due - today) / REN_DAY_MS);
                if (n >= 0 && n <= 7) out.push({ ...base, tab:'renewals', tone:'purple', icon:'event_upcoming', tag:`Pre-Renewal · ${n === 0 ? 'Today' : 'in ' + n + ' days'}`, meta:`${renInr(s.netFee)} due ${due}`, acts:['remind'] });
            }
        });
        const order = { red:0, amber:1, blue:2, purple:3 };
        return out.sort((a, b) => order[a.tone] - order[b.tone]);
    }
    const NR_BTN = {
        wa:{ l:'WhatsApp', i:'chat' }, call:{ l:'Call', i:'call' }, remind:{ l:'Remind', i:'chat' },
        renew:{ l:'Renew', i:'autorenew' }, modify:{ l:'Modify', i:'edit_calendar' }, view:{ l:'View Seat', i:'event_seat' }
    };
    function nrDo(kind, id){
        const i = nrItems().find(x => x.id === id);
        if (kind === 'renew') return openRenewModal(id);
        if (kind === 'modify') return renOpenManage(id);
        if (kind === 'view') { navTo('renewal'); setTimeout(() => renSelect(id), 0); return; }
        if (!i) return;
        if (kind === 'wa' || kind === 'remind') return nrWA(i.phone, i.msg);
        if (kind === 'call') {
            const p = String(i.phone || '').replace(/\D/g, '');
            if (!p) return toast('No phone number on file', 'wn');
            location.href = 'tel:+91' + p.slice(-10);
        }
    }
    function renderNotifs(){
        const items = nrItems();
        const cnt = t => t === 'all' ? items.length : items.filter(i => i.tab === t).length;
        const act = items.filter(i => i.tone === 'red' || i.tone === 'amber').length;
        document.getElementById('nrAct').textContent = `${act} Actionable`;
        document.getElementById('nrTabs').innerHTML = [['all','All'],['renewals','Renewals'],['overdue','Overdue'],['holds','Holds']]
            .map(([k, l]) => `<button class="nr-tab ${nrTab === k ? 'on' : ''}" onclick="nrSet('${k}')">${l} (${cnt(k)})</button>`).join('');
        const list = nrTab === 'all' ? items : items.filter(i => i.tab === nrTab);
        document.getElementById('notifList').innerHTML = list.map(i => `
            <div class="nr-card t-${i.tone}">
                <span class="nr-ic"><span class="mi">${i.icon}</span></span>
                <div class="nr-body">
                    <span class="nr-tag">${renEsc(i.tag)}</span>
                    <div class="nr-t">${renEsc(i.title)}</div>
                    <div class="nr-m">${renEsc(i.meta)}</div>
                    <div class="nr-acts">${i.acts.map(k => `<button class="nr-btn" onclick="nrDo('${k}','${i.id}')"><span class="mi">${NR_BTN[k].i}</span>${NR_BTN[k].l}</button>`).join('')}</div>
                </div>
            </div>`).join('') || `<div class="nr-empty"><span class="mi">task_alt</span>Nothing needs action. Everyone is on track.</div>`;
    }
    // Read state for reminders (keyed by student + tab), kept in the browser so it survives reloads.
    let nbReadSet = new Set();
    try { nbReadSet = new Set(JSON.parse(localStorage.getItem('libra_nb_read') || '[]')); } catch (e) { nbReadSet = new Set(); }
    function nbKey(i){ return i.id + ':' + i.tab; }
    function nbIsRead(i){ return nbReadSet.has(nbKey(i)); }
    function nbSave(){ try { localStorage.setItem('libra_nb_read', JSON.stringify([...nbReadSet])); } catch (e) {} }
    function markAllRead(){
        DB.notifications.forEach(n => n.read = true);
        try { nrItems().forEach(i => nbReadSet.add(nbKey(i))); } catch (e) {}
        nbSave(); renderNotifs(); updateBadges();
        toast('All marked as read', 'ok');
    }
    function nbOpen(id, tab){ nbReadSet.add(id + ':' + tab); nbSave(); openAllNotifs(); }
    function markRead(id){const n=DB.notifications.find(x=>x.id===id);if(n)n.read=true;renderNotifs();updateBadges();}
    function delNotif(id){DB.notifications=DB.notifications.filter(x=>x.id!==id);renderNotifs();updateBadges();}
    function clearNotifs(){DB.notifications=[];renderNotifs();updateBadges();toast('Cleared','ok');}

    // ═══ SETTINGS ═══
    function saveSettings(){DB.settings.fine=+gv('s-fine');DB.settings.days=+gv('s-days');DB.settings.waNumber=gv('s-wa');DB.settings.name=gv('s-name');toast('Settings saved!','ok');}

    // ═══ MODALS ═══
    function openM(id){
        const pre={
            mCollectFee:populateModal_cf,
            mIssueBook:()=>populateIssueModal(null),
            mReturnBook:populateReturnModal,
            mAddStaff:buildPermList,
            mGenInv:()=>{document.getElementById('gi-stu').innerHTML='<option value="">-- Select --</option>'+DB.students.map(s=>`<option value="${s.id}">${s.fname} ${s.lname}</option>`).join('');},
            mAllocSeat:()=>{document.getElementById('as-stu').innerHTML='<option value="">-- Select --</option>'+DB.students.map(s=>`<option value="${s.id}">${s.fname} ${s.lname}</option>`).join('');document.getElementById('as-bt').innerHTML='<option value="">-- Select --</option>'+DB.batches.map(b=>`<option value="${b.id}">${b.name}</option>`).join('');document.getElementById('as-st').innerHTML='<option value="">-- Select Batch First --</option>';},
            mWaQR:()=>{setTimeout(initWaQR,100);},
            mEnroll:()=>{document.getElementById('en-dt').value=new Date().toISOString().split('T')[0];populateBatchSelects();}
        };
        if(pre[id])pre[id]();
        document.getElementById(id)?.classList.add('open');
    }
    function closeM(id){document.getElementById(id)?.classList.remove('open');}
    // Modals close ONLY via the × button or Cancel — NOT on outside click.

    // ═══ UTILITIES ═══
    function gv(id){const el=document.getElementById(id);return el?el.value.trim():'';}
    function fmt(n){if(n>=100000)return'₹'+(n/100000).toFixed(1)+'L';if(n>=1000)return'₹'+n.toLocaleString();return'₹'+n;}
    // Format a date string (YYYY-MM-DD or any parseable) to "28 Mar 2026"; returns '—' for null/empty/0000
    function fmtDate(v){if(!v||v==='-'||v.startsWith('0000'))return'—';const d=new Date(v);if(isNaN(d))return v;return d.toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'});}
    function batchName(id){const b=DB.batches.find(x=>x.id===id);return b?b.name:'Unknown';}
    function bTag(bId){const b=DB.batches.find(x=>x.id===bId);if(!b)return'<span class="tag">—</span>';const cls=b.name.includes('Morning')||b.name.includes('Early')?'tpn':b.name.includes('Evening')?'tis':b.name.includes('Night')?'tac':'tav';return`<span class="tag ${cls}">${batchEmoji(b.name)} ${b.name}</span>`;}
    function batchEmoji(n){const m={'Early Morning':'wb_twilight','Morning':'wb_sunny','Afternoon':'light_mode','Evening':'wb_twilight','Night':'bedtime','Late Night':'dark_mode'};return `<span class="mi sm" style="vertical-align:middle">${m[n]||'schedule'}</span>`;}
    function addActivity(icon,bg,text){DB.activities.unshift({icon,bg,text,time:'Just now'});if(DB.activities.length>20)DB.activities.pop();}
    function addNotif(type,title,msg){DB.notifications.unshift({id:Date.now(),type,title,msg,time:'Just now',read:false});}
    // ── Bell dropdown: shows the 5 most urgent reminders, scrolls for more ──
    function nbUpdate(){
        let items = [];
        try { items = nrItems(); } catch (e) { items = []; }
        const unread = items.filter(i => !nbIsRead(i)).length;
        const c = document.getElementById('nbCount');
        if (c) { c.textContent = unread > 99 ? '99+' : unread; c.style.display = unread ? 'block' : 'none'; }
        const panel = document.getElementById('nbPanel');
        if (panel && panel.classList.contains('open')) nbDraw(items);
    }
    function nbDraw(items){
        const list = document.getElementById('nbList');
        if (!list) return;
        list.innerHTML = items.map(i => `
            <div class="nbp-it t-${i.tone}${nbIsRead(i) ? ' read' : ''}" onclick="nbOpen('${i.id}','${i.tab}')">
                <span class="nbp-ic"><span class="mi">${i.icon}</span></span>
                <div class="nbp-b">
                    <div class="nbp-tag">${renEsc(i.tag)}</div>
                    <div class="nbp-n" title="${renEsc(i.title)}">${renEsc(i.title)}</div>
                    <div class="nbp-m">${renEsc(i.meta)}</div>
                </div>
                <span class="nbp-dot" aria-hidden="true"></span>
            </div>`).join('') || `<div class="nbp-empty">Nothing needs action right now.</div>`;
    }
    function toggleNbPanel(e){
        if (e) e.stopPropagation();
        const panel = document.getElementById('nbPanel');
        const bell = document.getElementById('nbBell');
        if (!panel || !bell) return;
        if (panel.classList.contains('open')) return closeNbPanel();
        const r = bell.getBoundingClientRect();
        panel.style.top = (r.bottom + 10) + 'px';
        panel.style.right = Math.max(12, window.innerWidth - r.right) + 'px';
        panel.style.left = 'auto';
        panel.classList.add('open');
        bell.setAttribute('aria-expanded', 'true');
        nbDraw(nrItems());
    }
    function closeNbPanel(){
        document.getElementById('nbPanel')?.classList.remove('open');
        document.getElementById('nbBell')?.setAttribute('aria-expanded', 'false');
    }
    function openAllNotifs(){ closeNbPanel(); navTo('notifications'); }
    document.addEventListener('click', e => {
        const panel = document.getElementById('nbPanel');
        if (panel && panel.classList.contains('open') && !panel.contains(e.target) && !e.target.closest('#nbBell')) closeNbPanel();
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeNbPanel(); });
    function updateBadges(){
        // Renewal badge
        const today=new Date();today.setHours(0,0,0,0);
        const in7=new Date(today);in7.setDate(in7.getDate()+7);
        const renDue=DB.students.filter(s=>{const d=new Date(s.dueDate);return d<=in7;}).length;
        const bRen=document.getElementById('b-renewal');if(bRen)bRen.textContent=renDue;
        const pf=DB.students.filter(x=>x.feeStatus!=='paid').length;
        const od=DB.transactions.filter(t=>t.status==='overdue').length;
        const un=DB.notifications.filter(n=>!n.read).length;
        const ab=Object.values(DB.attendance).filter(v=>v==='absent').length;
        document.getElementById('b-fee').textContent=pf;document.getElementById('b-overdue').textContent=od;
        document.getElementById('b-notif').textContent=un;document.getElementById('b-absent').textContent=ab;
        document.getElementById('notifDot')&&(document.getElementById('notifDot').style.display='none');
        nbUpdate();
    }
    function refreshAll(){updateBadges();const active=document.querySelector('.page.active');if(active){const id=active.id.replace('page-','');renderPage(id);}else renderDash();}
    function globalSearch(v){if(!v.trim())return;const s=DB.students.find(x=>`${x.fname} ${x.lname} ${x.id}`.toLowerCase().includes(v.toLowerCase()));const bk=DB.books.find(x=>`${x.title} ${x.author}`.toLowerCase().includes(v.toLowerCase()));if(s){navTo('students');document.getElementById('stuSrchInp').value=v;stuSrch(v);}else if(bk){navTo('books');bkSrch(v);}}
    function toast(msg,type='ok'){const c=document.getElementById('toastWrap');const t=document.createElement('div');t.className=`toast ${type}`;const ic={ok:'✅',er:'❌',wn:'⚠️',wa:'💬'};t.innerHTML=`${ic[type]||''} ${msg}`;c.appendChild(t);setTimeout(()=>{t.style.animation='tOut .3s ease forwards';setTimeout(()=>t.remove(),300);},3500);}

    // ── PRO LOGOUT SLIDE-OUT TOAST ──
    let _logoutEl = null;
    function logoutToast() {
        if (_logoutEl) return; // already open
        const staffName = <?= json_encode($staffName) ?>;
        const staffRole = <?= json_encode($staffRole) ?>;
        const el = document.createElement('div');
        el.className = 'logout-toast';
        el.innerHTML = `
    <div class="lt-top">
      <div class="lt-icon"><span class="mi" style="color:var(--ro);font-size:20px">power_settings_new</span></div>
      <div>
        <div class="lt-title">Logging out?</div>
        <div class="lt-sub">Your session will end immediately</div>
      </div>
    </div>
    <div class="lt-meta">
      <span class="mi sm" style="color:var(--tx3)">badge</span>
      Signed in as <strong style="color:var(--tx);margin-left:3px">${staffName}</strong>
      <span style="margin-left:auto;color:var(--tx3)">${staffRole}</span>
    </div>
    <div class="lt-actions">
      <button class="lt-cancel" onclick="closeLogoutToast()">Stay</button>
      <button class="lt-confirm" onclick="doLogout()">
        <span class="mi sm">logout</span> Yes, Logout
      </button>
    </div>`;
        document.body.appendChild(el);
        _logoutEl = el;
    }
    function closeLogoutToast() {
        if (!_logoutEl) return;
        _logoutEl.classList.add('closing');
        setTimeout(() => { if (_logoutEl) { _logoutEl.remove(); _logoutEl = null; } }, 260);
    }
    function doLogout() {
        if (_logoutEl) {
            const btn = _logoutEl.querySelector('.lt-confirm');
            if (btn) { btn.innerHTML = '<span class="mi sm">hourglass_empty</span> Logging out…'; btn.disabled = true; }
        }
        setTimeout(() => { window.location.href = 'logout.php'; }, 400);
    }
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogoutToast(); });

    // ═══ INIT ═══

    // ═══════════════════════════════════════════════════════════
    // API-BACKED OVERRIDES — replace in-memory-only functions
    // ═══════════════════════════════════════════════════════════

    // ── ENROLL STUDENT ──
    async function enrollStudent() {
        const fn=gv('en-fn'), ln=gv('en-ln'), bt=gv('en-bt');
        if (!fn || !bt) return toast('First name and batch required', 'er');
        // join_date: use selected date or today, formatted as YYYY-MM-DD for the API
        const joinDateRaw = gv('en-dt') || new Date().toISOString().slice(0,10);
        const months = +gv('en-dur') || 1;
        const dueDate = gv('en-due') || (() => {
            const d = new Date(joinDateRaw); d.setMonth(d.getMonth() + months);
            return d.toISOString().split('T')[0];
        })();
        const payload = {
            fname: fn, lname: ln, phone: gv('en-ph'), batch_id: bt,
            seat_type: gv('en-ac'), seat: gv('en-st'), course: gv('en-co'),
            join_date: joinDateRaw,
            months: months,
            due_date: dueDate,
            base_fee: +gv('en-fe'), discount_type: gv('en-disc-type'),
            discount_value: +gv('en-disc-val') || 0,
            discount_reason: gv('en-disc-reason')
        };
        const res = await apiPost('add_student', payload);
        if (res.error) return toast(res.error, 'er');
        const waCheck = document.getElementById('en-wa');
        closeM('mEnroll');
        toast(`${fn} enrolled for ${months} month${months>1?'s':''}!`, 'ok');
        // ── Reset form ──
        ['en-fn','en-ln','en-ph','en-em','en-ad','en-co','en-dt','en-st',
            'en-fe','en-net-fe','en-disc-val','en-disc-reason','en-due'].forEach(id => {
            const el = document.getElementById(id); if (el) el.value = '';
        });
        const btEl = document.getElementById('en-bt'); if (btEl) btEl.value = '';
        const acEl = document.getElementById('en-ac'); if (acEl) acEl.value = 'non-ac';
        const dtEl = document.getElementById('en-disc-type'); if (dtEl) dtEl.value = 'none';
        const durEl = document.getElementById('en-dur'); if (durEl) durEl.value = '1';
        const waEl = document.getElementById('en-wa'); if (waEl) waEl.checked = true;
        const feeNote = document.getElementById('en-fee-note'); if (feeNote) feeNote.style.display = 'none';
        // Reset join date to today and recalculate due date
        const enDtEl = document.getElementById('en-dt');
        if (enDtEl) { enDtEl.value = new Date().toISOString().split('T')[0]; calcEnrollDueDate(); }
        await reloadDB();
        if (waCheck && waCheck.checked) {
            const newStu = DB.students.find(x => x.id === res.id);
            if (newStu) setTimeout(() => waQuick(newStu.id, 'welcome'), 800);
        }
    }

    // ── ARCHIVE STUDENT (soft delete) ──
    async function delStu(id) {
        const s = DB.students.find(x => x.id === id);
        const name = s ? `${s.fname} ${s.lname}` : 'this student';
        if (!confirm(`Archive "${name}"?\n\nThis will move them to Archived Students — their invoices and history are preserved. You can restore them anytime.`)) return;
        const res = await apiPost('archive_student', { id });
        if (res.error) return toast(res.error, 'er');
        toast(`"${name}" archived`, 'wn');
        auditLog('archive_student', `Archived student <strong>${name}</strong>`);
        await reloadDB();
        // update archived badge
        loadArchivedBadge();
    }

    // ── LOAD ARCHIVED BADGE COUNT ──
    async function loadArchivedBadge() {
        try {
            const res = await apiGet('get_archived_students');
            const count = (res.students || []).length;
            const badge = document.getElementById('b-archived');
            if (badge) { badge.textContent = count; badge.style.display = count > 0 ? '' : 'none'; }
        } catch(e) {}
    }

    // ── LOAD & RENDER ARCHIVED STUDENTS ──
    let _archivedList = [];
    async function loadArchived() {
        document.getElementById('archTable').innerHTML = '<tr><td colspan="9" style="text-align:center;padding:28px;color:var(--tx3)">Loading…</td></tr>';
        try {
            const res = await apiGet('get_archived_students');
            _archivedList = res.students || [];
            renderArchived('');
        } catch(e) {
            document.getElementById('archTable').innerHTML = '<tr><td colspan="9" style="text-align:center;padding:28px;color:var(--ro)">Failed to load archived students.</td></tr>';
        }
    }

    let archPage=1, archPerPage=10;
    function renderArchived(srch) {
        const list = srch ? _archivedList.filter(s =>
            `${s.fname} ${s.lname} ${s.phone} ${s.course||''}`.toLowerCase().includes(srch.toLowerCase())
        ) : _archivedList;

        // Update stats
        const totalDues = _archivedList.reduce((a,s) => a + (+s.net_fee - +s.paid_amt), 0);
        const totalPaid = _archivedList.reduce((a,s) => a + +s.paid_amt, 0);
        document.getElementById('arch-count').textContent = _archivedList.length;
        document.getElementById('arch-dues').textContent = fmt(Math.max(0, totalDues));
        document.getElementById('arch-paid').textContent = fmt(totalPaid);
        document.getElementById('archMeta').textContent = `${list.length} student(s)`;

        const feeTag = st => { const m={paid:'tpd',pending:'tpn',partial:'tpart',overdue:'tod'}; return `<span class="tag ${m[st]||'tac'}">${st}</span>`; };
        const bName = bid => DB.batches.find(b=>b.id==bid)?.name || '—';

        if (!list.length) {
            document.getElementById('archTable').innerHTML = `<tr><td colspan="9" style="text-align:center;padding:32px;color:var(--tx3)">${srch ? 'No matches found.' : '🎉 No archived students.'}</td></tr>`;
            document.getElementById('archPagI').textContent='';
            document.getElementById('archPagB').innerHTML='';
            return;
        }

        const archTotal=list.length, archPages=Math.ceil(archTotal/archPerPage)||1;
        archPage=Math.min(archPage,archPages);
        const archSl=list.slice((archPage-1)*archPerPage,archPage*archPerPage);

        document.getElementById('archTable').innerHTML = archSl.map(s => {
            const bal = +s.net_fee - +s.paid_amt;
            const archivedOn = s.archived_at ? new Date(s.archived_at).toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'}) : '—';
            const initials = ((s.fname||'?')[0] + (s.lname||'')[0]).toUpperCase();
            return `<tr>
                <td>
                    <div style="display:flex;align-items:center;gap:9px">
                        <div style="width:30px;height:30px;border-radius:8px;background:${s.color||'#9aa3b8'};display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff;flex-shrink:0">${initials}</div>
                        <div><div style="font-weight:600;font-size:12px">${s.fname} ${s.lname||''}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${s.id}</div></div>
                    </div>
                </td>
                <td style="font-size:12px">${bName(s.batch_id)}</td>
                <td style="font-size:12px">${s.course||'—'}</td>
                <td style="font-size:12px;font-family:var(--fm)">${s.phone||'—'}</td>
                <td>${feeTag(s.fee_status||'pending')}</td>
                <td style="font-size:12px;color:${bal>0?'var(--ro)':'var(--em)'};font-weight:${bal>0?'700':'400'}">₹${bal}</td>
                <td style="font-size:11px;color:var(--tx3)">${archivedOn}</td>
                <td style="font-size:11px;color:var(--tx3)">${s.archived_by||'—'}</td>
                <td>
                    <div style="display:flex;gap:6px">
                        <button class="btn" style="background:var(--em);color:#fff;font-size:10px;padding:4px 9px" onclick="restoreStudent('${s.id}','${s.fname} ${s.lname||''}')"><span class="mi sm">restore</span> Restore</button>
                        <button class="btn bd" style="font-size:10px;padding:4px 9px" onclick="permDeleteStudent('${s.id}','${s.fname} ${s.lname||''}')"><span class="mi sm">delete_forever</span></button>
                    </div>
                </td>
            </tr>`;
        }).join('');
        document.getElementById('archPagI').textContent=`${archSl.length} of ${archTotal}`;
        let archPb='';for(let i=1;i<=archPages;i++) archPb+=`<div class="pb2 ${i===archPage?'active':''}" onclick="archPage=${i};renderArchived(document.getElementById('archSrch').value||'')">${i}</div>`;
        document.getElementById('archPagB').innerHTML=archPb;
    }

    async function restoreStudent(id, name) {
        if (!confirm(`Restore "${name}" back to active students?`)) return;
        const res = await apiPost('restore_student', { id });
        if (res.error) return toast(res.error, 'er');
        toast(`"${name}" restored!`, 'ok');
        auditLog('restore_student', `Restored student <strong>${name}</strong>`);
        await reloadDB();
        await loadArchived();
        loadArchivedBadge();
    }

    async function permDeleteStudent(id, name) {
        if (!confirm(`⚠️ PERMANENTLY delete "${name}"?\n\nThis CANNOT be undone. All their data will be lost forever.`)) return;
        if (!confirm(`Are you absolutely sure? Type-check: this will delete all records for "${name}".`)) return;
        const res = await apiPost('perm_delete_student', { id });
        if (res.error) return toast(res.error, 'er');
        toast(`"${name}" permanently deleted`, 'er');
        auditLog('perm_delete_student', `Permanently deleted student <strong>${name}</strong>`);
        await loadArchived();
        loadArchivedBadge();
    }

    // ── SAVE BATCH (add/edit) ──
    async function saveBatch() {
        const nm=gv('ab-nm'), st=gv('ab-st'), et=gv('ab-et'), ts=+gv('ab-ts'), fe=+gv('ab-fe'), ac=+gv('ab-ac');
        if (!nm || !st || !et || !ts || !fe) return toast('Fill required fields', 'er');
        const payload = { name: nm, start_time: st, end_time: et, total_seats: ts, base_fee: fe, ac_extra: ac };
        if (editBatchIdx >= 0) payload.id = DB.batches[editBatchIdx].id;
        const res = await apiPost('save_batch', payload);
        if (res.error) return toast(res.error, 'er');
        toast(editBatchIdx >= 0 ? `"${nm}" updated!` : `Batch "${nm}" created!`, 'ok');
        editBatchIdx = -1;
        closeM('mAddBatch');
        document.getElementById('mAddBatchTitle').textContent = 'Add New Batch';
        document.getElementById('batchSaveBtn').textContent = 'Add Batch';
        await reloadDB();
    }

    // ── DELETE BATCH ──
    async function delBatch(idx) {
        if (!confirm('Delete batch?')) return;
        const res = await apiPost('delete_batch', { id: DB.batches[idx].id });
        if (res.error) return toast(res.error, 'er');
        toast('Deleted', 'wn');
        await reloadDB();
    }

    // ── ALLOC SEAT ──
    async function allocSeat() {
        const stuId=gv('as-stu'), bId=gv('as-bt'), seat=gv('as-st');
        if (!stuId || !bId || !seat) return toast('Fill all fields', 'er');
        const res = await apiPost('alloc_seat', { student_id: stuId, batch_id: bId, seat });
        if (res.error) return toast(res.error, 'er');
        closeM('mAllocSeat');
        toast(`Seat ${seat} allocated!`, 'ok');
        await reloadDB();
    }

    // ── ADD BOOK ──
    async function addBook() {
        const tl=gv('bk-tl');
        if (!tl) return toast('Title required', 'er');
        const res = await apiPost('add_book', {
            title: tl, author: gv('bk-au'), isbn: gv('bk-is'),
            category: gv('bk-ca'), copies: +gv('bk-cp') || 1, shelf: gv('bk-sh')
        });
        if (res.error) return toast(res.error, 'er');
        closeM('mAddBook');
        toast(`"${tl}" added!`, 'ok');
        await reloadDB();
    }

    // ── ISSUE BOOK ──
    async function issueBook() {
        const stuId=gv('ib-stu'), bkId=gv('ib-bk');
        if (!stuId || !bkId) return toast('Select student and book', 'er');
        const res = await apiPost('issue_book', { student_id: stuId, book_id: bkId });
        if (res.error) return toast(res.error, 'er');
        closeM('mIssueBook');
        toast('Book issued!', 'ok');
        await reloadDB();
    }

    // ── RETURN BOOK ──
    async function returnBook() {
        const txId=gv('rb-tx'), cond=gv('rb-cd');
        if (!txId) return toast('Select transaction', 'er');
        const fine = +gv('rb-fn') || 0;
        const res = await apiPost('return_book', { tx_id: txId, fine, condition: cond });
        if (res.error) return toast(res.error, 'er');
        closeM('mReturnBook');
        toast(`Returned!${fine > 0 ? ' Fine: ₹' + fine : ''}`, 'ok');
        await reloadDB();
    }

    // ── COLLECT FEE ──
    async function collectFee() {
        const stuId = gv('cf-stu');
        if (!stuId) return toast('Select student', 'er');
        const mode = gv('cf-mode'), isSplit = mode === 'split' || mode === 'split2';
        let amt, modeStr;
        if (isSplit) {
            const a1 = +gv('cf-a1') || 0, a2 = +gv('cf-a2') || 0;
            amt = a1 + a2; modeStr = `${gv('cf-m1')} ₹${a1} + ${gv('cf-m2')} ₹${a2}`;
        } else {
            amt = +gv('cf-amt') || 0; modeStr = mode;
        }
        if (!amt) return toast('Enter amount', 'er');
        const disc     = Math.max(0, +gv('cf-disc') || 0);
        const paidDate = gv('cf-paid-date') || new Date().toISOString().slice(0, 10);
        const remarks  = gv('cf-rem') || '';
        if (disc >= amt) return toast('Discount cannot equal or exceed amount', 'er');

        // Client-side cap check (server also enforces this)
        const me = window._me;
        const isAdmin = !me || me.role === 'admin';
        if (!isAdmin && disc > 0) {
            const actP = me?.actPerms || (me?.act_perms ? (typeof me.act_perms === 'string' ? JSON.parse(me.act_perms) : me.act_perms) : {});
            if (!actP['apply_discount']) return toast('You do not have permission to apply discounts', 'er');
            const maxDisc = +me?.perm_discount_max || 0;
            if (maxDisc > 0 && disc > maxDisc) return toast(`Discount cannot exceed ₹${maxDisc.toLocaleString('en-IN')} (your limit)`, 'er');
        }
        const res = await apiPost('collect_fee', {
            student_id:       stuId,
            amount:           amt,
            mode:             modeStr,
            month:            gv('cf-mo') || new Date().toLocaleDateString('en-IN', {month:'long', year:'numeric'}),
            payment_discount: disc,
            paid_date:        paidDate,
            remarks:          remarks,
        });
        if (res.error) return toast(res.error, 'er');
        const bal       = res.balance || 0;
        const effective = amt - disc;
        const waCheck   = document.getElementById('cf-wa');
        closeM('mCollectFee');
        const dEl = document.getElementById('cf-disc'); if (dEl) dEl.value = '';
        const pdEl = document.getElementById('cf-paid-date'); if (pdEl) pdEl.value = '';
        toast(`₹${effective} collected${disc > 0 ? ` (₹${disc} discount)` : ''}${bal > 0 ? ` — ₹${bal} pending` : ''}!`, 'ok');
        await reloadDB();
        if (waCheck && waCheck.checked) {
            setTimeout(() => waQuick(stuId, res.fee_status === 'paid' ? 'fee_receipt' : 'partial_payment'), 600);
        }
    }

    // ── GENERATE INVOICE ──
    async function genInvoice() {
        const stuId=gv('gi-stu'), amt=+gv('gi-am');
        if (!stuId || !amt) return toast('Fill required', 'er');
        const res = await apiPost('gen_invoice', {
            student_id: stuId, amount: amt,
            type: gv('gi-tp'), month: gv('gi-mo') || new Date().toLocaleDateString('en-IN',{month:'long',year:'numeric'})
        });
        if (res.error) return toast(res.error, 'er');
        closeM('mGenInv');
        toast('Invoice generated!', 'ok');
        await reloadDB();
    }

    // ── ADD EXPENSE ──
    async function addExp() {
        const nm=gv('ex-nm'), am=+gv('ex-am');
        if (!nm || !am) return toast('Fill required', 'er');
        const res = await apiPost('add_expense', {
            name: nm, amount: am, category: gv('ex-ca'),
            date: gv('ex-dt') || new Date().toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}),
            notes: gv('ex-nt')
        });
        if (res.error) return toast(res.error, 'er');
        closeM('mExpense');
        toast('Expense added!', 'ok');
        await reloadDB();
    }

    // ── DELETE EXPENSE ──
    async function delExp(id) {
        const res = await apiPost('delete_expense', { id });
        if (res.error) return toast(res.error, 'er');
        toast('Removed', 'wn');
        await reloadDB();
    }

    // ── SAVE ATTENDANCE ──
    async function saveAtt() {
        const res = await apiPost('save_attendance', {
            date: new Date().toISOString().split('T')[0],
            attendance: DB.attendance
        });
        if (res.error) return toast(res.error, 'er');
        const p = Object.values(DB.attendance).filter(v=>v==='present').length;
        addActivity('<span class="mi sm">fact_check</span>','rgba(2,132,199,.12)',`Attendance: <strong>${p}/${DB.students.length}</strong> present`);
        toast(`Saved! ${p} present`, 'ok');
        updateBadges();
    }

    // ── SAVE STAFF ──
    async function saveStaff() {
        const nm=gv('sf-nm'), rl=gv('sf-rl'), em=gv('sf-em');
        if (!nm || !rl || !em) return toast('Fill required', 'er');
        const perms = {};
        PERMS.forEach(p => { const el=document.getElementById('perm-'+p.key); perms[p.key]=el?el.checked:false; });
        const actPerms = {};
        ACTION_PERMS.forEach(a => { const el=document.getElementById('act-'+a.key); actPerms[a.key]=el?el.checked:false; });
        const discMaxEl = document.getElementById('sf-disc-max');
        perms.discount_max = discMaxEl ? Math.max(0, +discMaxEl.value || 0) : 0;
        const payload = {
            name: nm, role: rl, email: em,
            phone: gv('sf-ph'), username: gv('sf-un'), password: gv('sf-pw'), perms, actPerms
        };
        if (editStaffIdx >= 0) payload.id = DB.staff[editStaffIdx].id;

        // Optimistically update local DB first so table shows immediately
        if (editStaffIdx >= 0) {
            Object.assign(DB.staff[editStaffIdx], { name: nm, role: rl, email: em, phone: gv('sf-ph'), username: gv('sf-un'), perms, actPerms });
        } else {
            DB.staff.push({ id: 'SF-' + Date.now(), name: nm, role: rl, email: em, phone: gv('sf-ph'), username: gv('sf-un') || nm.split(' ')[0].toLowerCase(), perms, actPerms, status: 'active' });
        }
        toast(editStaffIdx >= 0 ? `${nm} updated!` : `${nm} added!`, 'ok');
        editStaffIdx = -1;
        closeM('mAddStaff');
        document.getElementById('staffModalTitle').textContent = 'Add Staff';
        document.getElementById('staffSaveBtn').textContent = 'Add Staff';
        renderStaff(); // render immediately with local data
        document.getElementById('staffCount').textContent = `${DB.staff.length} staff`;

        // Then try to persist to server in background
        try {
            const res = await apiPost('save_staff', payload);
            if (res && res.error) { toast('Server: ' + res.error, 'wn'); }
            else { await reloadDB(); } // refresh from server to get proper IDs
        } catch(e) {
            // API not available — local data already shown above
        }
    }

    // ── DELETE STAFF ──
    async function delStaff(idx) {
        if (!confirm('Remove?')) return;
        const staffId = DB.staff[idx]?.id;
        DB.staff.splice(idx, 1); // optimistic local remove
        toast('Removed', 'wn');
        renderStaff();
        try {
            if (staffId) await apiPost('delete_staff', { id: staffId });
        } catch(e) { /* API not available — local removal already done */ }
    }

    // ── MARK NOTIFICATION READ ──
    async function markRead(id) {
        await apiPost('mark_read', { id });
        const n = DB.notifications.find(x => x.id === id);
        if (n) n.read = true;
        renderNotifs(); updateBadges();
    }

    // ── DELETE NOTIFICATION ──
    async function delNotif(id) {
        await apiPost('delete_notif', { id });
        DB.notifications = DB.notifications.filter(x => x.id !== id);
        renderNotifs(); updateBadges();
    }

    // ── CLEAR ALL NOTIFICATIONS ──
    async function clearNotifs() {
        await apiGet('clear_notifs');
        DB.notifications = [];
        renderNotifs(); updateBadges(); toast('Cleared', 'ok');
    }

    // ── SAVE SETTINGS ──
    async function saveSettings() {
        try {
            const payload = {
                name:      gv('s-name'),
                phone:     gv('s-phone'),
                email:     gv('s-email'),
                addr:      gv('s-addr'),
                fine:      +gv('s-fine'),
                days:      +gv('s-days'),
                wa_number: gv('s-wa'),
                ac_fee:    +gv('s-acfee'),
                upi_id:    gv('s-upi') || '7282071620@okaxis'
            };
            const res = await apiPost('save_settings', payload);
            if (res && res.error) return toast('❌ ' + res.error, 'er');
            // Update in-memory state immediately
            DB.settings.name  = payload.name;
            DB.settings.phone = payload.phone;
            DB.settings.email = payload.email;
            DB.settings.addr  = payload.addr;
            DB.settings.fine  = payload.fine;
            DB.settings.days  = payload.days;
            DB.settings.waNumber = payload.wa_number;
            DB.settings.acFee = payload.ac_fee;
            DB.settings.upiId = payload.upi_id;
            toast('✅ Settings saved to database!', 'ok');
        } catch(e) {
            toast('❌ Save failed: ' + e.message, 'er');
        }
    }

    // ── WA SEND LOG (persist to DB) ──
    const _origWaSend = typeof waSend === 'function' ? waSend : null;
    async function logWA(to, preview, type) {
        DB.waSendLog.unshift({ time: new Date().toLocaleTimeString(), to, preview: preview.slice(0,40)+'…', type });
        await apiPost('log_wa', { to, preview: preview.slice(0,60), type });
    }

    // ── RELOAD ALL DATA FROM SERVER ──
    async function reloadDB() {
        await initData();
        const active = document.querySelector('.page.active');
        if (active) {
            const id = active.id.replace('page-', '');
            renderPage(id);
        }
    }

    // ── OVERRIDE addActivity / addNotif to be no-ops (server handles them) ──
    function addActivity(icon, bg, text) {
        DB.activities.unshift({ icon, bg, text, time: 'Just now' });
        if (DB.activities.length > 20) DB.activities.pop();
    }
    function addNotif(type, title, msg) {
        DB.notifications.unshift({ id: Date.now(), type, title, msg, time: 'Just now', read: false });
    }

    // ── SETTINGS PAGE: populate from DB ──
    function renderSettings() {
        const s = DB.settings;
        // Load biometric device panel
        loadSettingsBio();
        const map = {
            's-name':  s.name  ?? '',
            's-phone': s.phone ?? '',
            's-email': s.email ?? '',
            's-addr':  s.addr  ?? '',
            's-fine':  s.fine  ?? 5,
            's-days':  s.days  ?? 14,
            's-acfee': s.acFee ?? 200,
            's-wa':    s.waNumber ?? '',
            's-upi':   s.upiId ?? '7282071620@okaxis'
        };
        Object.entries(map).forEach(([id, val]) => {
            const el = document.getElementById(id);
            if (el) el.value = val;
        });
        // Update sidebar library name
        const nameEl = document.getElementById('sidebar-lib-name');
        if (nameEl && s.name) nameEl.textContent = s.name;
        // Apply logo preview if already loaded
        if (s.logoUrl) applyLogo(s.logoUrl);
    }

    // ═══ CHANGE PASSWORD ═══
    async function doChangePassword() {
        const cur = document.getElementById('cp-cur').value;
        const nw  = document.getElementById('cp-new').value;
        const cf  = document.getElementById('cp-cf').value;
        if (!cur || !nw || !cf) return toast('Fill all fields', 'er');
        if (nw.length < 6) return toast('Password must be 6+ characters', 'er');
        if (nw !== cf) return toast('Passwords do not match', 'er');
        try {
            const res = await apiPost('change_password', { current_password: cur, new_password: nw });
            if (res.success) {
                toast('Password updated!', 'ok');
                closeM('mChangePw');
                document.getElementById('cp-cur').value = '';
                document.getElementById('cp-new').value = '';
                document.getElementById('cp-cf').value = '';
            } else {
                toast(res.error || 'Failed to update', 'er');
            }
        } catch(e) {
            toast('Error: ' + e.message, 'er');
        }
    }


    // ══════════════════════════════════════════════════════════════
    // ═══ FEATURE 11: STUDENT RENEWAL SYSTEM ═══════════════════════
    // ══════════════════════════════════════════════════════════════
    let renewStudentId = null;

    // ══════════════════════════════════════════════════════════════
    // ═══ RENEWAL PAGE (reference layout) ═══════════════════════════
    // Grace = 1–7 days after due date (gate still open, reminders go out).
    // Overdue hold = more than 7 days late (soft hold on the seat).
    // ══════════════════════════════════════════════════════════════
    const REN_GRACE_DAYS = 7;
    const REN_DAY_MS = 86400000;
    let renBatch = null, renFilter = 'all', renSel = null;

    function renEsc(v){ return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
    function renDayOf(v){
        if (!v || v === '-') return null;
        const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v));
        const d = m ? new Date(+m[1], +m[2]-1, +m[3]) : new Date(v);
        if (isNaN(d)) return null;
        d.setHours(0,0,0,0);
        return d;
    }
    function renStatus(s){
        const today = new Date(); today.setHours(0,0,0,0);
        const due = renDayOf(s.dueDate);
        const late = due ? Math.round((today - due) / REN_DAY_MS) : 0;
        if (late <= 0) return { key: s.feeStatus === 'paid' ? 'paid' : 'current', late: 0, due };
        const h = renHolds[s.id];
        if (h) {
            const until = renDayOf(h.hold_until);
            if (until && until >= today) return { key: 'hold', late, due, hold: { ...h, until } };
        }
        if (late <= REN_GRACE_DAYS) return { key: 'grace', late, due };
        return { key: 'overdue', late, due };
    }
    function renSeatNo(v){ const m = /(\d+)\s*$/.exec(String(v ?? '')); return m ? String(parseInt(m[1], 10)) : ''; }
    function renInr(n){ return '₹' + Math.round(+n || 0).toLocaleString('en-IN'); }
    function renAvatar(s, cls){
        const ini = ((s.fname?.[0] || '') + (s.lname?.[0] || '')).toUpperCase();
        return `<span class="rw-av ${cls||''}" style="background:${renEsc(s.color || '#3d6ff0')}">${renEsc(ini)}</span>`;
    }

    function renDraw() {
        const batches = DB.batches || [];
        if (!renBatch || !batches.find(b => b.id === renBatch)) renBatch = batches[0]?.id || null;

        const rows = DB.students.map(s => ({ s, st: renStatus(s) }));
        const graceN = rows.filter(x => x.st.key === 'grace').length;
        const overN  = rows.filter(x => x.st.key === 'overdue').length;
        const paidN  = rows.filter(x => x.st.key === 'paid').length;
        const total  = DB.students.length;
        const seatsTotal = batches.reduce((a,b) => a + (+b.total || 0), 0);
        const seatsOcc   = batches.reduce((a,b) => a + (+b.occupied || 0), 0);
        const seatsFree  = Math.max(0, seatsTotal - seatsOcc);
        const pct = (n, d) => d ? Math.round(n / d * 100) : 0;

        document.getElementById('rwKpis').innerHTML = `
          <div class="rw-kpi">
            <div class="rw-kpi-ic" style="background:linear-gradient(135deg,#16a34a,#22c55e)"><span class="mi">how_to_reg</span></div>
            <div class="rw-kpi-mid"><div class="rw-kpi-lb">Active · Paid</div><div class="rw-kpi-vl">${paidN} / ${total}</div></div>
            <div class="rw-kpi-end"><span class="rw-pill g">${pct(paidN,total)}% paid</span></div>
          </div>
          <div class="rw-kpi">
            <div class="rw-kpi-ic" style="background:linear-gradient(135deg,#f59e0b,#fbbf24)"><span class="mi">lock_clock</span></div>
            <div class="rw-kpi-mid"><div class="rw-kpi-lb">Grace</div><div class="rw-kpi-vl">${graceN}</div></div>
            <div class="rw-kpi-end"><span class="rw-pill y">${pct(graceN,total)}% of total</span></div>
          </div>
          <div class="rw-kpi">
            <div class="rw-kpi-ic" style="background:linear-gradient(135deg,#dc2626,#ef4444)"><span class="mi">error</span></div>
            <div class="rw-kpi-mid"><div class="rw-kpi-lb">Overdue hold</div><div class="rw-kpi-vl">${overN}</div></div>
            <div class="rw-kpi-end"><span class="rw-pill ${overN ? 'r' : 'g'}">${overN ? 'Action needed' : 'All clear'}</span></div>
          </div>
          <div class="rw-kpi">
            <div class="rw-kpi-ic" style="background:linear-gradient(135deg,#0d9488,#14b8a6)"><span class="mi">event_seat</span></div>
            <div class="rw-kpi-mid"><div class="rw-kpi-lb">Available seats</div><div class="rw-kpi-vl">${seatsFree}</div></div>
            <div class="rw-kpi-end"><span class="rw-pill g">${pct(seatsFree,seatsTotal)}% free</span></div>
          </div>`;

        const bRen = document.getElementById('b-renewal');
        if (bRen) bRen.textContent = graceN + overN;

        renderRwLayout(rows, batches);
        renderRwQueue(rows);
        renderRwDetail(rows);
        renderRwGate(rows);
    }

    function renderRwLayout(rows, batches) {
        const el = document.getElementById('rwLayout');
        const b = batches.find(x => x.id === renBatch);
        if (!b) { el.innerHTML = '<div class="rw-empty">No batches yet.</div>'; return; }
        const tabs = batches.map(x => `<button class="rw-tab ${x.id === renBatch ? 'on' : ''}" onclick="renPickBatch('${x.id}')">${renEsc(x.name)} <em>${x.occupied}/${x.total}</em></button>`).join('');
        const here = rows.filter(x => x.s.batchId === b.id);
        const bySeat = {};
        here.forEach(x => { const k = renSeatNo(x.s.seat); if (k && !bySeat[k]) bySeat[k] = x; });
        const total = Math.min(+b.total || 0, 400);
        let cells = '';
        for (let i = 1; i <= total; i++) {
            const label = seatLbl(b.name, i);
            const occ = bySeat[String(i)];
            if (!occ) { const rr = relVacantRec(b.id, i); cells += rr ? `<button type="button" class="rw-seat vac rel" onclick="renVacClick('${b.id}',${i})"><span class="mi">chair</span><span>${label}</span><small>Available</small></button>` : `<div class="rw-seat vac"><span>${label}</span><small>Vacant</small></div>`; continue; }
            const cls = occ.st.key === 'overdue' ? 'od' : occ.st.key === 'grace' ? 'gr' : 'ok';
            const sel = renSel === occ.s.id ? ' sel' : '';
            if (occ.st.key === 'hold') {
                const hu = renDayOf(occ.st.hold.until);
                cells += `<button class="rw-seat hd${sel}" onclick="renSeatClick('${occ.s.id}')" title="${renEsc(occ.s.fname)} ${renEsc(occ.s.lname)}"><span class="mi">verified_user</span><span>${label}</span><small>${renEsc(occ.s.fname)} · ${renEsc(renShort(hu))}</small></button>`;
            } else {
                cells += `<button class="rw-seat ${cls}${sel}" onclick="renSeatClick('${occ.s.id}')" title="${renEsc(occ.s.fname)} ${renEsc(occ.s.lname)}"><span>${label}</span><small>${renEsc(occ.s.fname)}</small></button>`;
            }
        }
        el.innerHTML = `
          <div class="rw-hd"><div class="rw-t">Seat Layout — ${renEsc(b.name)}</div><span class="rw-kpi-note">${here.length} of ${b.total} filled</span></div>
          <div class="rw-tabs">${tabs}</div>
          <div class="rw-legend">
            <span><i style="background:#22c55e"></i>Paid</span><span><i style="background:#f59e0b"></i>Grace</span>
            <span><i style="background:#ef4444"></i>Overdue</span><span><i style="background:#2563eb"></i>Extended</span><span><i style="background:#cbd5e1"></i>Vacant</span>
          </div>
          <div class="rw-seats">${cells || '<div class="rw-empty">No seats in this batch.</div>'}</div>`;
    }

    function renPickBatch(id) { renBatch = id; renderRenewal(); }
    function renSelect(id) { renSel = id; renSeatView = null; renderRenewal(); }
    function renSetFilter(f) { renFilter = f; Object.keys(pgState).forEach(k => { pgState[k].p = 1; }); renderRenewal(); }

    // Most urgent first: overdue hold, grace, then soonest due date.
    function renSorted(rows) {
        const rank = k => ({ overdue: 0, grace: 1, hold: 2, current: 3, paid: 4 })[k] ?? 5;
        return rows.slice().sort((a, b) => {
            const r = rank(a.st.key) - rank(b.st.key);
            if (r) return r;
            if (a.st.key === 'overdue' || a.st.key === 'grace') return b.st.late - a.st.late;
            const da = a.st.due ? a.st.due.getTime() : Infinity;
            const db = b.st.due ? b.st.due.getTime() : Infinity;
            return da - db;
        });
    }
    function renDaysLeft(x) {
        const today = new Date(); today.setHours(0,0,0,0);
        return x.st.due ? Math.round((x.st.due - today) / REN_DAY_MS) : null;
    }
    function renSeatTxt(s) { return s.seat ? renEsc(s.seat) : '—'; }
    // Billing cycle = the calendar month before the due date (due 5 Dec -> cycle 1 Nov – 30 Nov)
    function renCycleTxt(due){
        if (!due) return '—';
        const d = new Date(due);
        const a = new Date(d.getFullYear(), d.getMonth() - 1, 1);
        const b = new Date(d.getFullYear(), d.getMonth(), 0);
        return `${renShort(a)} – ${renShort(b)}`;
    }

    function renderRwQueue(rows) {
        const el = document.getElementById('rwQueue');
        const all = renSorted(rows);
        const cnt = k => rows.filter(x => x.st.key === k).length;
        const released = relAll().filter(r => !r.restored);
        const tab = (k, lbl, n) => `<button class="rw-tab ${renFilter === k ? 'on' : ''}" onclick="renSetFilter('${k}')">${lbl} <em>${n}</em></button>`;
        const tabs = `<div class="rw-tabs">${tab('all','All',all.length)}${tab('grace','Grace',cnt('grace'))}${tab('overdue','Overdue hold',cnt('overdue'))}${tab('hold','Extended',cnt('hold'))}${tab('released','Released log',released.length)}</div>`;

        if (renFilter === 'released') {
            const rows = released.slice().reverse();
            const rpg = pgSlice('released', rows);
            const body = rpg.items.map(r => {
                const d = new Date(r.at);
                const when = d.toLocaleDateString('en-IN', { day:'numeric', month:'short' }) + ' · ' + d.toLocaleTimeString('en-IN', { hour:'numeric', minute:'2-digit' });
                const fresh = Date.now() - d.getTime() < 86400000;
                const ini = (String(r.name).split(' ').map(w => w[0] || '').join('').slice(0, 2)).toUpperCase();
                const cur = DB.students.find(q => q.id === r.sid);
                const moved = !!(cur && cur.seat);
                const movedB = moved ? DB.batches.find(q => q.id === cur.batchId) : null;
                const occ = DB.students.find(q => q.id !== r.sid && q.batchId === r.batchId && q.seat && String(q.seat) === String(r.seat)) || null;
                const seatNo = moved ? cur.seat : r.seat;
                const seatBatch = moved ? (movedB ? movedB.name : r.batchName) : r.batchName;
                const btnPrimary = occ
                    ? `<button type="button" class="rw-btn" onclick="viewSeatOf('${occ.id}')">View Seat</button>`
                    : `<button type="button" class="rw-btn" onclick="relAllocate('${r.id}')">Allocate</button>`;
                const btnRe = (!occ && !moved) ? `<button type="button" class="rw-btn" onclick="openReactivate('${r.id}')">Re-assign</button>` : '';
                const subSeat = moved ? `<div class="rw-sub">Moved from ${renEsc(r.seat)}</div>` : (fresh ? '<div class="rw-sub" style="color:#16a34a">● Just released</div>' : '');
                return `<tr class="row rl-tr ${moved ? 'rl-moved' : ''}">
                    <td><div class="rw-nm">${renEsc(seatNo)} · ${renEsc(seatBatch)}</div>${subSeat}</td>
                    <td><div class="rw-who"><span class="rw-av" style="background:#64748b">${renEsc(ini)}</span><div style="min-width:0"><div class="rw-nm">${renEsc(r.name)}</div><div class="rw-sub">${renEsc(r.sid)}${r.phone ? ' · ' + renEsc(r.phone) : ''}</div></div></div></td>
                    <td><div class="rw-nm">${renEsc(when)}</div></td>
                    <td><span class="rw-pill r">${renEsc(r.reason)}</span><div class="rw-sub">${renInr(r.dueAmt)} ${r.due === 'keep' ? 'in Due Ledger' : 'waived'}</div></td>
                    <td><div class="rw-act">${btnPrimary}${btnRe}<button type="button" class="rw-btn" onclick="relLog('${r.id}')">Log</button></div></td>
                </tr>`;
            }).join('');
            el.innerHTML = `
              <div class="rw-hd"><div class="rw-t">Overdue Hold &amp; Grace Queue</div></div>${tabs}
              <div class="rw-table-wrap"><table class="rw-table">
                <thead><tr><th>Seat</th><th>Previous student</th><th>Released at</th><th>Reason &amp; due</th><th>Actions</th></tr></thead>
                <tbody>${body || `<tr><td colspan="5"><div class="rw-empty">No seats released yet. Releases made from now on appear here.</div></td></tr>`}</tbody>
              </table></div>
              ${pgBar('released', rpg)}
              <div class="rw-foot">${rows.length} release${rows.length === 1 ? '' : 's'} recorded</div>`;
            return;
        }

        const list = renFilter === 'all' ? all : all.filter(x => x.st.key === renFilter);
        const qpg = pgSlice('queue_' + renFilter, list);
        const body = qpg.items.map(x => {
            const s = x.s, b = DB.batches.find(q => q.id === s.batchId);
            const left = renDaysLeft(x);
            const k = x.st.key;
            let pill;
            if (k === 'overdue')    pill = `<span class="rw-pill r">Overdue · D${x.st.late}</span>`;
            else if (k === 'grace') pill = `<span class="rw-pill y">Grace · Locked</span>`;
            else if (k === 'hold')  pill = `<span class="rw-pill b">Hold till ${renShort(x.st.hold.until)}</span>`;
            else if (left === null) pill = `<span class="rw-pill n">No due date</span>`;
            else if (k === 'paid')  pill = `<span class="rw-pill g">Paid · ${left}d left</span>`;
            else                    pill = `<span class="rw-pill b">Pending · ${left}d left</span>`;
            const late = k === 'grace' || k === 'overdue' || k === 'hold';
            const cls = k === 'overdue' ? 'od' : k === 'grace' ? 'gr' : k === 'hold' ? 'hd' : '';
            const primary = late
                ? `<button class="rw-btn pri" onclick="event.stopPropagation();renOpenHold('${s.id}')">Extend</button>`
                : `<button class="rw-btn pri" onclick="event.stopPropagation();openRenewModal('${s.id}')">Renew</button>`;
            return `<tr class="row ${cls} ${renSel === s.id ? 'sel' : ''}" onclick="renSelect('${s.id}')">
                <td><div class="rw-nm">${renSeatTxt(s)}</div><div class="rw-sub">${renEsc(b ? b.name : 'No batch')}</div></td>
                <td><div class="rw-who">${renAvatar(s)}<div style="min-width:0"><div class="rw-nm">${renEsc(s.fname)} ${renEsc(s.lname)}</div><div class="rw-sub">${renEsc(s.id)}</div></div></div></td>
                <td><div class="rw-nm">${renEsc(renCycleTxt(s.dueDate))}</div><div class="rw-sub">Due ${renEsc(renShort(s.dueDate ? new Date(s.dueDate) : null))}</div></td>
                <td>${pill}</td>
                <td><div class="rw-act">${primary}<button type="button" class="rw-more" aria-label="More actions" onclick="renOpenMenu(event,'${s.id}')"><span class="mi sm">more_vert</span></button></div></td>
            </tr>`;
        }).join('');
        el.innerHTML = `
          <div class="rw-hd"><div class="rw-t">Overdue Hold &amp; Grace Queue</div></div>${tabs}
          <div class="rw-table-wrap"><table class="rw-table">
            <thead><tr><th>Seat</th><th>Student</th><th>Cycle &amp; Due</th><th>Status</th><th></th></tr></thead>
            <tbody>${body || `<tr><td colspan="5"><div class="rw-empty">${rows.length ? 'Nothing in this tab.' : 'No students yet.'}</div></td></tr>`}</tbody>
          </table></div>
          ${pgBar('queue_' + renFilter, qpg)}
          <div class="rw-foot">Showing ${list.length} of ${all.length} student${all.length === 1 ? '' : 's'} · ${cnt('grace') + cnt('overdue')} late</div>`;
    }

    // ── Seat holds: extend / modify (saved on the server in seat_holds) ──
    let renHolds = {}, renHist = {}, renFetchingHolds = false, holdCtx = null;
    const REN_HOLD_MAX_DAYS = 60;
    const REN_REASONS = ['Student requested extension (Promise to pay)', 'Fee dispute under review', 'Medical or emergency leave', 'Management approval', 'Other'];

    function renIso(d){ return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`; }
    function renAddDays(base, n){ const d = new Date(base); d.setDate(d.getDate() + n); return d; }
    function renShort(d){ return d ? d.toLocaleDateString('en-IN', { day:'numeric', month:'short' }) : ''; }
    function renFind(id){ const s = DB.students.find(x => x.id === id); return s ? { s, st: renStatus(s) } : null; }

    // Public entry point: draw now, then refresh holds from the server and draw again.

    // ── Hold & Reminder Rules (saved per browser; wiring into status logic is next step) ──
    const HR_DEF = { graceDays:5, bufferDays:3, slotLock:true, graceLabel:'reserved', maxExt:2, releaseMode:'manual', smartGate:'block', cycleAnchor:'old', remPre:true, preDays:3, remGrace:true, remOverdue:true, remHold:true, dupGuard:true, cancelOnPay:true, winFrom:'08:30', winTo:'20:00', lang:'hinglish' };
    function hrLoad(){ try { const v = JSON.parse(localStorage.getItem('libra_hold_rules') || 'null'); return v ? { ...HR_DEF, ...v } : { ...HR_DEF }; } catch (e) { return { ...HR_DEF }; } }
    let HR_SAVED = hrLoad();
    let HR = { ...HR_SAVED };
    function hrChanges(){ return Object.keys(HR_DEF).filter(k => HR[k] !== HR_SAVED[k]).length; }
    function hrSet(k, v){ HR[k] = v; hrRender(); }
    function hrTog(k){ HR[k] = !HR[k]; hrRender(); }
    function hrStep(k, d, min, max){ HR[k] = Math.min(max, Math.max(min, (+HR[k] || 0) + d)); hrRender(); }
    function hrSave(){ try { localStorage.setItem('libra_hold_rules', JSON.stringify(HR)); } catch (e) {} HR_SAVED = { ...HR }; hrRender(); toast('Rules saved on this device', 'ok'); }
    function hrDiscard(){ HR = { ...HR_SAVED }; hrRender(); toast('Changes discarded', 'wn'); }
    function hrReset(){ HR = { ...HR_DEF }; hrRender(); toast('Defaults loaded. Save to apply.', 'wn'); }
    function hrTab(t){
        if (t === 'general') return navTo('settings');
        if (t === 'wa') return navTo('whatsapp');
        if (t === 'hold') return;
        toast('This section is coming soon', 'wn');
    }
    function hrSw(k, label){ return `<button type="button" class="hr-sw ${HR[k] ? 'on' : ''}" role="switch" aria-checked="${HR[k] ? 'true' : 'false'}" aria-label="${label}" onclick="hrTog('${k}')"><span></span></button>`; }
    function hrStp(k, min, max, unit){ return `<div class="hr-step"><button type="button" onclick="hrStep('${k}',-1,${min},${max})" aria-label="Decrease">−</button><span>${HR[k]} ${unit}</span><button type="button" onclick="hrStep('${k}',1,${min},${max})" aria-label="Increase">+</button></div>`; }
    function hrRender(){
        const root = document.getElementById('hrRoot'); if (!root) return;
        const g = +HR.graceDays, bf = +HR.buffer || +HR.bufferDays;
        const ch = hrChanges();
        const items = (() => { try { return nrItems(); } catch (e) { return []; } })();
        const unread = items.filter(i => !nbIsRead(i)).length;
        const branch = ([...(document.querySelector('.tb-branch')?.childNodes || [])].filter(n => n.nodeType === 3).map(n => n.textContent).join('').trim() || 'current branch');
        const graceName = HR.graceLabel === 'reserved' ? 'Grace · Reserved' : 'Grace · Locked';
        const nodes = [
            { n:'Active · Paid', c:'#16a34a', d:'1 Nov – 30 Nov', s:'Gate ON · Full Access' },
            { n:graceName, c:'#f59e0b', d:`+${g} Days · 1–${g} Dec`, s:'Gate ON · Due Warning' },
            { n:'Overdue · Soft Hold', c:'#ef4444', d:`+${bf} Days · ${g + 1}–${g + bf} Dec`, s:'Gate Blocked · Extension Allowed' },
            { n:'Released / Vacant', c:'#94a3b8', d:`After ${g + bf} Dec`, s: HR.releaseMode === 'manual' ? 'Manual Review · Available for Allotment' : 'Auto-vacated · Available for Allotment', dash:true }
        ];
        const tl = nodes.map((x, i) => `
            <div class="hr-tn ${x.dash ? 'dashL' : ''}" style="--c:${x.c}">
                <div class="hr-tn-r"><span class="hr-dot ${x.dash ? 'empty' : ''}"></span></div><div class="hr-tn-n">${renEsc(x.n)}</div>
                <div class="hr-tn-d">${renEsc(x.d)}</div>
                <div class="hr-tn-s">${renEsc(x.s)}</div>
            </div>`).join('');
        const seg = (k, opts) => `<div class="hr-seg">${opts.map(([v, l]) => `<button type="button" class="${HR[k] === v ? 'on' : ''}" onclick="hrSet('${k}','${v}')">${renEsc(l)}</button>`).join('')}</div>`;
        const sel = (k, opts) => `<select class="hr-sel" onchange="hrSet('${k}',this.value)">${opts.map(([v, l]) => `<option value="${v}" ${HR[k] === v ? 'selected' : ''}>${renEsc(l)}</option>`).join('')}</select>`;
        const row = (t, h, ctl) => `<div class="hr-row"><div class="hr-rl"><div class="hr-rt">${t}</div><div class="hr-rh">${h}</div></div><div class="hr-rc">${ctl}</div></div>`;
        const chips = arr => arr.map(([c, l]) => `<span class="hr-chip ${c}">${renEsc(l)}</span>`).join('');
        const rem = (k, t, sched, chipArr, extra) => `<div class="hr-row"><div class="hr-rl"><div class="hr-rt">${t}</div><div class="hr-rh"><span class="hr-sched">${sched}</span></div></div><div class="hr-rc">${chips(chipArr)}${extra || ''}${hrSw(k, t)}</div></div>`;

        root.innerHTML = `
          <div class="hr-top">
            <div><div class="hr-title">Hold &amp; Reminder Rules</div><div class="hr-sub">Configure seat lifecycle timelines, auto-release policies, extension limits &amp; WhatsApp reminders</div></div>
            <div class="hr-acts">
              <button type="button" class="hr-bell" aria-label="Notifications" onclick="toggleNbPanel(event)"><span class="mi">notifications</span>${unread ? `<b>${unread}</b>` : ''}</button>
              <button type="button" class="hr-btn" onclick="navTo('audit')"><span class="mi">receipt_long</span>Audit Log</button>
              <button type="button" class="hr-btn" onclick="hrReset()"><span class="mi">undo</span>Reset Defaults</button>
            </div>
          </div>
          <div class="hr-tabs">
            <button type="button" class="hr-tab" onclick="hrTab('general')">General &amp; Branches</button>
            <button type="button" class="hr-tab" onclick="hrTab('plans')">Batch &amp; Fee Plans</button>
            <button type="button" class="hr-tab on" onclick="hrTab('hold')">Hold &amp; Reminder Rules</button>
            <button type="button" class="hr-tab" onclick="hrTab('wa')">WhatsApp &amp; SMS Templates</button>
            <button type="button" class="hr-tab" onclick="hrTab('gate')">Smart Gate Integration</button>
          </div>

          <div class="hr-card hr-pv">
            <div class="hr-pv-hd">
              <div><div class="hr-pv-t">Live Lifecycle Preview (Example: 1 Nov Admission)</div><div class="hr-pv-s">Visual timeline based on 1 Nov Admission · 1-Month Plan</div></div>
            </div>
            <div class="hr-tl">${tl}</div>
          </div>

          <div class="hr-grid">
            <div class="hr-col">
              <section class="hr-card">
                <div class="hr-ch"><span class="hr-ci" style="--ib:#fef3c7;--ic:#d97706"><span class="mi">shield</span></span><div class="hr-ct">Grace &amp; Overdue Hold Lifecycle</div></div>
                ${row('Grace Period (After Cycle End)', 'Time allowed to pay before seat is marked overdue', hrStp('graceDays', 1, 15, 'days'))}
                ${row('Overdue Soft-Hold Buffer', 'Days seat remains held on hold before release review', hrStp('bufferDays', 1, 14, 'days'))}
                ${row('Batch-wise Slot Locking', "Lock only the student's assigned batch slot (not entire physical seat)", hrSw('slotLock', 'Batch-wise slot locking'))}
                ${row('Grace Status Label', 'Terminology displayed on student profile and desk view', seg('graceLabel', [['reserved', 'Grace · Reserved'], ['locked', 'Grace · Locked']]))}
              </section>
              <section class="hr-card">
                <div class="hr-ch"><span class="hr-ci" style="--ib:#dbeafe;--ic:#2563eb"><span class="mi">lock_open</span></span><div class="hr-ct">Auto-Release &amp; Extension Limits</div></div>
                ${row('Release Mode', 'Release seat only after admin approval vs auto-vacate after buffer', seg('releaseMode', [['manual', 'Manual Review'], ['auto', 'Auto-Release']]))}
                ${row('Max Extensions per Cycle', 'Max 3 days per extension', hrStp('maxExt', 1, 5, HR.maxExt == 1 ? 'time' : 'times'))}
                ${row('Smart Gate on Overdue', 'Access restricted on biometric gates after due date', sel('smartGate', [['block', 'Block Entry • Auto-unblock on pay'], ['allow', 'Allow Entry • Auto-lock on date']]))}
                ${row('Renewal Cycle Anchor', 'Calculate next cycle from original due date vs payment date', sel('cycleAnchor', [['old', 'Old Cycle Anchor (1 Dec – 31 Dec)'], ['pay', 'Payment Date Anchor']]))}
              </section>
            </div>
            <div class="hr-col">
              <section class="hr-card">
                <div class="hr-ch"><span class="hr-ci" style="--ib:#dcfce7;--ic:#16a34a"><span class="mi">notifications_active</span></span><div class="hr-ct">Automated Reminder Schedule</div></div>
                ${rem('remPre', 'Pre-Renewal Alert', `${HR.preDays} days before end`, [['wa', 'WhatsApp'], ['pt', 'Portal']], hrStp('preDays', 1, 7, 'days'))}
                ${rem('remGrace', 'Grace / Due Reminder', 'Day 1 &amp; Due Date · 09:00 AM', [['wa', 'WhatsApp'], ['gt', 'Gate Tag']])}
                ${rem('remOverdue', 'Overdue Escalation', 'Day 6 &amp; Day 8 · 09:00 AM', [['wa', 'WhatsApp'], ['sms', 'SMS']])}
                ${rem('remHold', 'Extended Hold Expiry', 'Promised date · 08:30 AM', [['wa', 'WhatsApp'], ['bell', 'Bell']])}
              </section>
              <section class="hr-card">
                <div class="hr-ch"><span class="hr-ci" style="--ib:#f3e8ff;--ic:#7c3aed"><span class="mi">shield_person</span></span><div class="hr-ct">Delivery &amp; Anti-Spam Guardrails</div></div>
                ${row('Duplicate Guard', 'Max 1 auto-reminder per student / 24h to avoid spam', hrSw('dupGuard', 'Duplicate guard'))}
                ${row('Cancel on Payment', 'Auto-clear reminder queue as soon as payment is recorded', hrSw('cancelOnPay', 'Cancel on payment'))}
                ${row('Send Time Window', 'Do not send automated messages outside these hours', `<input type="time" class="hr-time" value="${HR.winFrom}" onchange="hrSet('winFrom',this.value)"><span style="font-size:11px;color:#64748b">to</span><input type="time" class="hr-time" value="${HR.winTo}" onchange="hrSet('winTo',this.value)">`)}
                ${row('Default Message Language', 'Approved template language for higher engagement', sel('lang', [['hinglish', 'Hinglish (WhatsApp Approved)'], ['english', 'English'], ['hindi', 'Hindi']]))}
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:12px">
                  <button type="button" class="hr-btn" onclick="toast('Test sends need the WhatsApp API connection. Not sent.','wn')"><span class="mi">send</span>Send Test to Admin</button>
                  <button type="button" class="hr-btn" style="border:0;background:none;color:#2563eb;padding:0" onclick="navTo('whatsapp')">Edit Templates <span class="mi">arrow_forward</span></button>
                </div>
              </section>
            </div>
          </div>

          <div class="hr-foot">
            <div class="hr-fs"><span class="hr-fd ${ch ? '' : 'ok'}"></span>${ch ? `<b>${ch} unsaved rule change${ch === 1 ? '' : 's'}</b> · ` : 'All changes saved · '}Applies to <b>${renEsc(branch)}</b> (all branches)</div>
            <div class="hr-fa">
              <button type="button" class="hr-btn" onclick="hrDiscard()" ${ch ? '' : 'disabled'}>Discard</button>
              <button type="button" class="hr-btn pri" onclick="hrSave()" ${ch ? '' : 'disabled'}><span class="mi">check_circle</span>Save &amp; Apply Rules</button>
            </div>
          </div>`;
    }

    // ── Release seat: confirm modal, release history, post-release seat view ──
    const REL_REASONS = ['Non-payment (Due / Hold Expired)', 'Left the library', 'Moved to another batch', 'Other'];
    let relCtx = null, renSeatView = null;
    // Release log is per branch. The old shared key only migrates to the main branch.
    function relAll(){
        try {
            let raw = localStorage.getItem(REL_KEY);
            if (raw === null && IS_MAIN_BRANCH) raw = localStorage.getItem('libra_releases');
            return JSON.parse(raw || '[]');
        } catch (e) { return []; }
    }
    function relPut(arr){ try { localStorage.setItem(REL_KEY, JSON.stringify(arr)); } catch (e) {} }
    function relFind(id){ return relAll().find(r => String(r.id) === String(id)) || null; }
    function relVacantRec(bid, i){ const a = relAll().filter(r => !r.restored && r.batchId === bid && renSeatNo(r.seat) === String(i)); return a[a.length - 1] || null; }
    function renVacClick(bid, i){
        const r = relVacantRec(bid, i);
        if (!r) return toast('No release history for this seat yet', 'wn');
        renSeatView = r.id; renSel = null; renderRenewal();
    }
    function relLog(id){ openLogDrawer(id); }
    function viewSeatOf(id){ renFilter = 'all'; renSelect(id); }
    function relAllocate(id){ if (!id) return openM('mAllocSeat'); azOpen(id); }
    let rcCtx = null;
    const rcFmt = d => d ? d.toLocaleDateString('en-IN', { day:'numeric', month:'short', year:'numeric' }) : '—';
    const rcIso = d => d.toISOString().slice(0, 10);
    function rcDates(stu){
        const due = renDayOf(stu.dueDate);
        const today = new Date(); today.setHours(0, 0, 0, 0);
        const freshEnd = renAddDays(today, 30);
        return { cycle: renCycleTxt(stu.dueDate), oldNext: due ? renAddDays(due, 31) : null, freshStart: today, freshEnd, freshNext: renAddDays(freshEnd, 1) };
    }
    function rcAmt(){
        const c = rcCtx; if (!c) return null;
        const r = relFind(c.rid); if (!r) return null;
        const stu = DB.students.find(q => q.id === r.sid); if (!stu) return null;
        const owed = Math.max(0, (+stu.netFee || 0) - (+stu.paidAmt || 0));
        const b = DB.batches.find(q => q.id === r.batchId);
        return { c, r, stu, b, owed, late: c.late || 0, total: owed + (c.late || 0), occ: rcOcc(r, stu) };
    }
    function openReactivate(rid){
        const r = relFind(rid); if (!r) return;
        const stu = DB.students.find(q => q.id === r.sid); if (!stu) return toast('Student not found', 'er');
        const occ = rcOcc(r, stu);
        rcCtx = { rid: String(rid), anchor: occ ? 'fresh' : 'old', mode: 'UPI / QR', date: rcIso(new Date()), ref: '', late: 0, newSeat: '', gate: true, rem: true, wa: true };
        rcDraw();
        document.getElementById('mReactivate').classList.add('open');
    }
    function openRestore(rid){
        const r = relFind(rid); if (!r) return;
        const stu = DB.students.find(q => q.id === r.sid); if (!stu) return toast('Student not found', 'er');
        const b = DB.batches.find(q => q.id === r.batchId);
        const free = rcFree(b, stu.id);
        rcCtx = { rid: String(rid), restore: true, rmode: 'collect', anchor: 'old', mode: 'UPI / QR', date: rcIso(new Date()), ref: '', late: 0, newSeat: free.includes(r.seat) ? r.seat : (free[0] || ''), gate: true, rem: true, wa: true };
        rsDraw();
        document.getElementById('mRestore').classList.add('open');
    }
    function rsSeat(v){ if (!rcCtx) return; rcCtx.newSeat = v; rsDraw(); }
    function rsDraw(){
        const a = rcAmt(); if (!a) return;
        const { c, r, stu, owed, b } = a;
        const d = rcDates(stu);
        const bn = b ? b.name : (r.batchName || '');
        const free = rcFree(b, stu.id);
        if (!free.includes(c.newSeat)) c.newSeat = free.includes(r.seat) ? r.seat : (free[0] || '');
        const isPrev = c.newSeat === r.seat;
        document.getElementById('rsChips').innerHTML = `<span class="cf-chip">FROM RELEASED LOG · ${renEsc(stu.id)}</span><span class="cf-chip bad">Released ${renEsc(renShort(new Date(r.at)))}</span>`;
        document.getElementById('rsTitle').textContent = `Re-assign Seat to ${stu.fname} ${stu.lname}`;
        document.getElementById('rsSub').textContent = `Restore previous seat ${r.seat} or pick another vacant slot and settle pending due`;
        const seatOpts = free.map(x => `<option value="${renEsc(x)}" ${x === c.newSeat ? 'selected' : ''}>${renEsc(x)}${x === r.seat ? ' (Previous Seat)' : ''}</option>`).join('') || '<option value="">No seats available</option>';
        const modeCard = (v, t, sub) => `<button type="button" class="cf-anc ${c.rmode === v ? 'on' : ''}" onclick="rcSet('rmode','${v}')"><span class="cf-rd"></span><div style="min-width:0"><div class="cf-at">${t}</div><div class="cf-as">${sub}</div></div></button>`;
        const anc = (v, t, sub, nx, rec) => `<button type="button" class="cf-anc ${c.anchor === v ? 'on' : ''}" onclick="rcSet('anchor','${v}')"><span class="cf-rd"></span><div style="min-width:0"><div class="cf-at">${t}${rec ? '<span class="cf-rec">Recommended</span>' : ''}</div><div class="cf-as">${sub}</div><div class="cf-an">Next due: ${nx}</div></div></button>`;
        const modes = [['UPI / QR', 'qr_code'], ['Cash', 'payments'], ['Card', 'credit_card'], ['Bank Transfer', 'account_balance']];
        document.getElementById('rsBody').innerHTML = `
          <div class="cf-stu" style="justify-content:space-between">
            <div style="display:flex;gap:12px;align-items:center;min-width:0">${renAvatar(stu)}<div style="min-width:0"><div class="rw-nm">${renEsc(stu.fname)} ${renEsc(stu.lname)}</div><div class="rw-sub">${renEsc(stu.id)} · ${renEsc(stu.phone || '—')} · ${renEsc(bn)}</div></div></div>
            <div style="text-align:right"><div class="cf-k">Reason: ${renEsc(r.reason)}</div><span class="cf-hold" style="background:#fee2e2;color:#b91c1c">Due Ledger: ${renInr(owed)}</span></div>
          </div>
          <div>
            <div class="cf-lbl">Seat to Re-assign (${renEsc(bn)}) <span style="color:#dc2626">*</span></div>
            <div class="cf-seatrow"><select class="cf-sel" style="min-width:200px" onchange="rsSeat(this.value)">${seatOpts}</select>${free.length ? `<span class="cf-okchip"><span class="mi">check</span> ${renEsc(c.newSeat)} ${isPrev ? 'Vacant · Safe to Restore' : 'Available · No Conflict'}</span>` : ''}</div>
            <div class="cf-hint">Alternative vacant seats: ${free.filter(x => x !== c.newSeat).slice(0, 8).map(x => renEsc(x)).join(', ') || 'none'}</div>
          </div>
          <div>
            <div class="cf-lbl">Re-assign Mode <span style="color:#dc2626">*</span></div>
            <div class="cf-ancs">${modeCard('collect', 'Collect Fee & Activate', `Clear ${renInr(owed)} due &amp; set seat Active`)}${modeCard('hold', 'Restore as Extended Hold', 'Temporary pay-later hold (no fee now)')}</div>
          </div>
          <div>
            <div class="cf-lbl">Renewal Cycle Anchor <span style="color:#dc2626">*</span></div>
            <div class="cf-ancs">${anc('old', 'Old Cycle Anchor', renEsc(d.cycle), rcFmt(d.oldNext), true)}${anc('fresh', 'Fresh Start Cycle', `${rcFmt(d.freshStart)} – ${rcFmt(d.freshEnd)}`, rcFmt(d.freshNext), false)}</div>
          </div>
          <div class="cf-sum">
            <div class="cf-sh">Amount Summary</div>
            <div class="cf-row"><span>Pending Due / Monthly Fee (${renEsc(bn)})</span><strong>${renInr(owed)}</strong></div>
            <div class="cf-row"><span>Late Fee</span><span class="cf-late"><span>₹</span><input type="number" min="0" value="${c.late || 0}" oninput="rcLate(this.value)"><em>(Add / Waive)</em></span></div>
            <div class="cf-tot"><span>Total Payable Now</span><strong id="rsTotal">${renInr(a.total)}</strong></div>
          </div>
          <div>
            <div class="cf-lbl">Payment Mode <span style="color:#dc2626">*</span></div>
            <div class="cf-modes">${modes.map(([m, ic]) => `<button type="button" class="cf-mode ${c.mode === m ? 'on' : ''}" onclick="rcSet('mode','${m}')"><span class="mi">${ic}</span>${renEsc(m)}</button>`).join('')}</div>
          </div>
          <div class="cf-two">
            <div><div class="cf-lbl">Payment Date</div><input class="cf-in" type="date" value="${c.date}" oninput="rcCtx.date=this.value"></div>
            <div><div class="cf-lbl">UTR / Ref. No. (Optional)</div><input class="cf-in" value="${renEsc(c.ref)}" placeholder="e.g., 434289105672" oninput="rcCtx.ref=this.value"></div>
          </div>
          <label class="cf-ck"><input type="checkbox" ${c.rem ? 'checked' : ''} onchange="rcCtx.rem=this.checked">Settle ${renInr(owed)} Due Ledger flag &amp; link renewal to Seat ${renEsc(r.seat)} history</label>
          <label class="cf-ck"><input type="checkbox" ${c.gate ? 'checked' : ''} onchange="rcCtx.gate=this.checked">Unblock Smart Gate / Biometric access immediately</label>
          <label class="cf-ck"><input type="checkbox" ${c.wa ? 'checked' : ''} onchange="rcCtx.wa=this.checked">Send re-assignment &amp; receipt on WhatsApp${stu.phone ? ' (' + renEsc(stu.phone) + ')' : ''}</label>`;
        rcTotals();
    }
    let azCtx = null;
    const azEnd = (start, months) => { const e = new Date(start + 'T00:00:00'); e.setMonth(e.getMonth() + months); e.setDate(e.getDate() - 1); return e; };
    function azOpen(rid){
        const r = relFind(rid); if (!r) return;
        azCtx = { rid: String(rid), stuId: '', months: 1, start: rcIso(new Date()), admission: 0, mode: 'UPI / QR', date: rcIso(new Date()), ref: '', gate: true, wa: true };
        azDraw();
        document.getElementById('mAllocate').classList.add('open');
    }
    function azClose(){ document.getElementById('mAllocate')?.classList.remove('open'); azCtx = null; }
    function azSet(k, v){ if (!azCtx) return; azCtx[k] = v; azDraw(); }
    function azInfo(){
        const c = azCtx; if (!c) return null;
        const r = relFind(c.rid); if (!r) return null;
        const b = DB.batches.find(q => q.id === r.batchId);
        const stu = DB.students.find(q => q.id === c.stuId) || null;
        const monthly = stu ? (+stu.netFee || 0) : 0;
        const total = Math.max(0, monthly * c.months + (+c.admission || 0));
        return { c, r, b, stu, monthly, total, occ: rcOcc(r, { id: '' }) };
    }
    function azTotals(){
        const x = azInfo(); if (!x) return;
        const t = document.getElementById('azTotal'); if (t) t.textContent = renInr(x.total);
        const g = document.getElementById('azGo'); if (g) g.textContent = x.c.mode === 'Mark Due' ? `Allocate ${x.r.seat} & Mark Due` : `Allocate ${x.r.seat} & Collect ${renInr(x.total)}`;
    }
    function azSearch(q){
        if (!azCtx) return; azCtx.q = q;
        const list = document.getElementById('azRes'); if (!list) return;
        const k = String(q || '').trim().toLowerCase();
        const hits = DB.students.filter(s => !s.seat && (!k || `${s.fname} ${s.lname} ${s.id} ${s.phone || ''}`.toLowerCase().includes(k))).slice(0, 6);
        list.innerHTML = hits.length ? hits.map(s => `<button type="button" onclick="azSet('stuId','${s.id}')"><span>${renEsc(s.fname)} ${renEsc(s.lname)} <span style="color:#64748b">· ${renEsc(s.id)}</span></span><span style="color:#64748b;font-size:11px">${renEsc(s.phone || '')}</span></button>`).join('') : '<div class="cf-empty">No student without a seat matches</div>';
    }
    function azDraw(){
        const x = azInfo(); if (!x) return;
        const { c, r, b, stu, monthly, total, occ } = x;
        const bn = b ? b.name : (r.batchName || '');
        const end = azEnd(c.start, c.months);
        document.getElementById('azChips').innerHTML = `<span class="cf-chip">SEAT ${renEsc(r.seat)} · ${renEsc(bn.toUpperCase())}</span>${occ ? '<span class="cf-chip bad">Occupied</span>' : '<span class="cf-chip ok">Available · Vacant</span>'}`;
        document.getElementById('azTitle').textContent = `Allocate Seat ${r.seat}`;
        const hrs = b && b.startTime ? `${b.startTime} – ${b.endTime || ''}` : '';
        const sel = stu
            ? `<div class="cf-pick"><div style="display:flex;gap:10px;align-items:center;min-width:0">${renAvatar(stu)}<div style="min-width:0"><div class="rw-nm">${renEsc(stu.fname)} ${renEsc(stu.lname)}</div><div class="rw-sub">${renEsc(stu.id)} · ${renEsc(stu.phone || '—')}</div><span class="cf-hold" style="margin-top:4px;display:inline-block">No seat · ${renEsc(bn)}</span></div></div><button type="button" class="cf-map" onclick="azSet('stuId','')">Change</button></div>`
            : `<input class="cf-in" placeholder="Search student by name, ID, or phone..." value="${renEsc(c.q || '')}" oninput="azSearch(this.value)"><div class="cf-res" id="azRes"></div>`;
        const modes = [['UPI / QR', 'qr_code'], ['Cash', 'payments'], ['Card', 'credit_card'], ['Bank Transfer', 'account_balance'], ['Mark Due', 'event_note']];
        document.getElementById('azBody').innerHTML = `
          <div class="cf-stu" style="flex-direction:column;align-items:stretch;gap:4px">
            <div class="rw-nm" style="font-weight:600">${renEsc(bn)}${hrs ? ' · ' + renEsc(hrs) : ''} · ${renInr(monthly)}/mo</div>
            <div class="rw-sub">${r.hadHold ? '' : ''}Prev: ${renEsc(r.name)} (released ${renEsc(renShort(new Date(r.at)))} · ${renInr(r.dueAmt)} stays in ledger)</div>
          </div>
          <div>
            <div class="cf-seatrow" style="justify-content:space-between"><div class="cf-lbl" style="margin:0">Select Student <span style="color:#dc2626">*</span></div><div class="cf-seg"><button type="button" class="on">Existing / Waitlist</button><button type="button" onclick="toast('Add the new student from the Students page first','wn')">+ New Student</button></div></div>
            <div style="margin-top:6px">${sel}</div>
          </div>
          <div class="cf-trio">
            <div><div class="cf-lbl">Plan Duration <span style="color:#dc2626">*</span></div><select class="cf-sel" style="width:100%" onchange="azSet('months', +this.value)">${[1, 2, 3, 6].map(m => `<option value="${m}" ${m === c.months ? 'selected' : ''}>${m} Month${m > 1 ? 's' : ''}</option>`).join('')}</select></div>
            <div><div class="cf-lbl">Start Date <span style="color:#dc2626">*</span></div><input class="cf-in" type="date" value="${c.start}" onchange="azSet('start', this.value)"></div>
          </div>
          <div class="cf-cycle"><div class="cf-lbl">Cycle End &amp; Next Due</div><div class="cf-cyc-val">${renEsc(rcFmt(end))} · Due ${renEsc(rcFmt(renAddDays(end, 1)))}</div></div>
          <div class="cf-sum">
            <div class="cf-sh">Amount Summary</div>
            <div class="cf-row"><span>Monthly Fee (${renEsc(bn)} · ${c.months} Month${c.months > 1 ? 's' : ''})</span><strong>${renInr(monthly * c.months)}</strong></div>
            <div class="cf-row"><span>Admission / Registration Fee</span><input class="cf-in" style="width:90px;height:30px;text-align:right" type="number" min="0" value="${c.admission || 0}" oninput="azCtx.admission=+this.value||0;azTotals()"></div>
            <div class="cf-row"><span>Discount</span><strong>₹0</strong></div>
            <div class="cf-tot"><span>Total Payable Now</span><strong id="azTotal">${renInr(total)}</strong></div>
          </div>
          <div>
            <div class="cf-lbl">Payment Mode <span style="color:#dc2626">*</span></div>
            <div class="cf-grid5">${modes.map(([m, ic]) => `<button type="button" class="cf-mode ${c.mode === m ? 'on' : ''}" onclick="azSet('mode','${m}')"><span class="mi">${ic}</span>${renEsc(m)}</button>`).join('')}</div>
          </div>
          <div class="cf-two">
            <div><div class="cf-lbl">Payment Date</div><input class="cf-in" type="date" value="${c.date}" oninput="azCtx.date=this.value"></div>
            <div><div class="cf-lbl">Transaction / UTR Ref. (Optional)</div><input class="cf-in" value="${renEsc(c.ref)}" placeholder="e.g., 434289105672" oninput="azCtx.ref=this.value"></div>
          </div>
          <label class="cf-ck"><input type="checkbox" ${c.gate ? 'checked' : ''} onchange="azCtx.gate=this.checked">Activate Smart Gate / Biometric access immediately</label>
          <label class="cf-ck"><input type="checkbox" ${c.wa ? 'checked' : ''} onchange="azCtx.wa=this.checked">Send seat allotment &amp; receipt on WhatsApp${stu && stu.phone ? ' (' + renEsc(stu.phone) + ')' : ''}</label>`;
        if (!stu) azSearch(c.q || '');
        azTotals();
    }
    async function azConfirm(andPrint){
        const x = azInfo(); if (!x) return;
        const { c, r, stu, total, occ } = x;
        if (!stu) return toast('Select a student', 'wn');
        if (occ) return toast(`Seat ${r.seat} is already allocated`, 'wn');
        if (stu.seat) return toast('This student already has a seat', 'wn');
        if (!c.date) return toast('Choose a payment date', 'wn');
        const pay = c.mode !== 'Mark Due' && total > 0;
        if (pay) {
            const end = azEnd(c.start, c.months);
            const res = await apiPost('renew_student', { student_id: stu.id, amount: total, months: c.months, mode: c.mode, note: `Seat ${r.seat} allocation${c.ref ? ' | UTR ' + c.ref : ''}`, new_due_date: rcIso(end) });
            if (res.error) return toast(res.error, 'er');
        }
        const res2 = await apiPost('alloc_seat', { student_id: stu.id, batch_id: r.batchId, seat: r.seat });
        if (res2.error) return toast(res2.error, 'er');
        relPut(relAll().map(q => String(q.id) === String(c.rid) ? { ...q, restored: true } : q));
        toast(`Seat ${r.seat} allocated to ${stu.fname}`, 'ok');
        await reloadDB();
        renderRenewal();
        azClose();
        if (pay && c.wa) setTimeout(() => waQuick(stu.id, 'fee_receipt'), 600);
        if (andPrint) window.print();
    }
    function rcClose(){ document.getElementById('mReactivate')?.classList.remove('open'); document.getElementById('mRestore')?.classList.remove('open'); rcCtx = null; }
    function rcSet(k, v){ if (!rcCtx) return; rcCtx[k] = v; rcDraw(); }
    function rcLate(v){ if (!rcCtx) return; rcCtx.late = Math.max(0, +v || 0); rcTotals(); }
    function rcOcc(r, stu){ return DB.students.find(q => q.id !== stu.id && q.batchId === r.batchId && q.seat && String(q.seat) === String(r.seat)) || null; }
    function rcFree(b, stuId){
        if (!b) return [];
        const taken = new Set(DB.students.filter(q => q.batchId === b.id && q.seat && q.id !== stuId).map(q => String(q.seat)));
        const out = [];
        for (let i = 1; i <= (+b.total || 0); i++) { const l = seatLbl(b.name, i); if (!taken.has(l) && !taken.has(String(i))) out.push(l); }
        return out;
    }
    function rcTotals(){
        const a = rcAmt(); if (!a) return;
        if (a.c.restore) {
            const t = document.getElementById('rsTotal'); if (t) t.textContent = renInr(a.total);
            const g = document.getElementById('rsGo'); if (g) g.textContent = `Confirm Re-assign · ${renInr(a.total)}`;
            return;
        }
        const t = document.getElementById('cfTotal'); if (t) t.textContent = renInr(a.total);
        const g = document.getElementById('cfGoTxt');
        if (g) g.textContent = a.occ ? `Collect ${renInr(a.total)} & Assign Seat ${a.c.newSeat || '—'}` : `Collect ${renInr(a.total)} & Reactivate`;
    }
    function rcDraw(){
        if (rcCtx && rcCtx.restore) return rsDraw();
        const a = rcAmt(); if (!a) return;
        const { c, r, stu, owed, occ, b } = a;
        const d = rcDates(stu);
        const bn = b ? b.name : (r.batchName || '');
        const free = occ ? rcFree(b, stu.id) : [];
        if (occ && (!c.newSeat || !free.includes(c.newSeat))) c.newSeat = free[0] || '';
        document.querySelector('#mReactivate .cf-ico')?.classList.toggle('warn', !!occ);
        document.getElementById('cfTitle').textContent = occ ? 'Collect Fee & Allocate New Seat' : 'Collect Fee & Reactivate Seat';
        document.getElementById('cfSub').textContent = occ ? `Seat ${r.seat} is already allocated to another student. Collect fee and assign an available seat.` : 'Record renewal payment, confirm cycle dates & restore active seat status';
        document.getElementById('cfChips').innerHTML = occ
            ? `<span class="cf-chip">STUDENT: ${renEsc(`${stu.fname} ${stu.lname}`.toUpperCase())} · ${renEsc(bn.toUpperCase())}</span><span class="cf-chip bad">Seat ${renEsc(r.seat)} Occupied</span>`
            : `<span class="cf-chip">SEAT ${renEsc(r.seat)} · ${renEsc(bn.toUpperCase())}</span><span class="cf-chip ok">${r.hadHold ? 'Extended Hold' : 'Released'} → Active</span>`;
        const anc = (v, t, sub, nx, rec, note) => `<button type="button" class="cf-anc ${c.anchor === v ? 'on' : ''}" onclick="rcSet('anchor','${v}')"><span class="cf-rd"></span><div style="min-width:0"><div class="cf-at">${t}${rec ? '<span class="cf-rec">Recommended</span>' : ''}</div><div class="cf-as">${sub}</div><div class="cf-an">Next due: ${nx}${note ? ' ' + note : ''}</div></div></button>`;
        const oldCard = anc('old', 'Old Cycle Anchor', renEsc(d.cycle), rcFmt(d.oldNext), !occ, occ ? '(retains original billing)' : '');
        const freshCard = anc('fresh', 'Fresh Start Cycle', `${rcFmt(d.freshStart)} – ${rcFmt(d.freshEnd)}`, rcFmt(d.freshNext), !!occ, occ ? "(based on today's re-allocation)" : '');
        const modes = [['UPI / QR', 'qr_code'], ['Cash', 'payments'], ['Card', 'credit_card'], ['Bank Transfer', 'account_balance']];
        const holdTxt = r.holdUntil ? renShort(renDayOf(r.holdUntil)) : '—';
        const studentCard = occ
            ? `<div class="cf-stu" style="flex-direction:column;align-items:stretch">
                <div style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap"><div style="display:flex;gap:12px;align-items:center;min-width:0">${renAvatar(stu)}<div style="min-width:0"><div class="rw-nm">${renEsc(stu.fname)} ${renEsc(stu.lname)}</div><div class="rw-sub">${renEsc(stu.id)} · ${renEsc(stu.phone || '—')}</div></div></div><span class="cf-hold">Released on ${renEsc(renShort(new Date(r.at)))}</span></div>
                <div class="cf-kv3"><div><div class="cf-k">Last Paid</div><div class="cf-v">${renEsc(d.cycle)}</div></div><div><div class="cf-k">Original Due</div><div class="cf-v">${renEsc(renShort(renDayOf(stu.dueDate)))}</div></div><div style="text-align:right"><div class="cf-k">Held Till</div><div class="cf-v">${renEsc(holdTxt)}</div></div></div>
              </div>`
            : `<div class="cf-stu">
                <div style="display:flex;gap:12px;align-items:center;min-width:0">${renAvatar(stu)}<div style="min-width:0"><div class="rw-nm">${renEsc(stu.fname)} ${renEsc(stu.lname)}</div><div class="rw-sub">${renEsc(stu.id)} · ${renEsc(stu.phone || '—')}</div></div></div>
                <div class="cf-kv"><div><div class="cf-k">Last Paid</div><div class="cf-v">${renEsc(d.cycle)}</div></div><div><div class="cf-k">Original Due</div><div class="cf-v">${renEsc(renShort(renDayOf(stu.dueDate)))}</div></div>${r.hadHold && r.holdUntil ? `<span class="cf-hold">Held Till ${renEsc(holdTxt)}</span>` : ''}</div>
              </div>`;
        const occName = occ ? `${occ.fname} ${occ.lname}` : '';
        const warn = occ ? `<div class="cf-warn"><span class="mi">warning</span><div><b>Seat ${renEsc(r.seat)} is already allocated to ${renEsc(occName)} (${renEsc(occ.id)}).</b><div>Cannot reactivate ${renEsc(r.seat)} for ${renEsc(stu.fname)} ${renEsc(stu.lname)}. Please select an available seat below to complete renewal.</div></div></div>` : '';
        const seatBlock = occ ? `<div>
            <div class="cf-lbl">Assign New Seat (${renEsc(bn)}) <span style="color:#dc2626">*</span></div>
            <div class="cf-seatrow"><select class="cf-sel" onchange="rcSet('newSeat',this.value)">${free.map(x => `<option ${x === c.newSeat ? 'selected' : ''}>${renEsc(x)}</option>`).join('') || '<option value="">No seats available</option>'}</select>${free.length ? `<span class="cf-okchip"><span class="mi">check</span> ${renEsc(c.newSeat)} Available · No Conflict</span>` : ''}</div>
            <div class="cf-hint">Available seats in ${renEsc(bn)}: ${free.slice(0, 12).map(x => renEsc(x)).join(', ') || 'none'}</div>
          </div>` : '';
        document.getElementById('cfBody').innerHTML = `
          ${warn}
          ${studentCard}
          ${seatBlock}
          <div>
            <div class="cf-lbl">Renewal Cycle Anchor <span style="color:#dc2626">*</span></div>
            <div class="cf-ancs">${occ ? freshCard + oldCard : oldCard + freshCard}</div>
          </div>
          <div class="cf-sum">
            <div class="cf-sh">Amount Summary</div>
            <div class="cf-row"><span>Monthly Fee (${renEsc(bn)} · 1 Month)</span><strong>${renInr(owed)}</strong></div>
            <div class="cf-row"><span>Late Fee</span><span class="cf-late"><span>₹</span><input type="number" min="0" value="${c.late || 0}" oninput="rcLate(this.value)"><em>(Add / Waive)</em></span></div>
            <div class="cf-row"><span>Discount</span><strong>₹0</strong></div>
            <div class="cf-tot"><span>Total Payable Now</span><strong id="cfTotal">${renInr(a.total)}</strong></div>
          </div>
          <div>
            <div class="cf-lbl">Payment Mode <span style="color:#dc2626">*</span></div>
            <div class="cf-modes">${modes.map(([m, ic]) => `<button type="button" class="cf-mode ${c.mode === m ? 'on' : ''}" onclick="rcSet('mode','${m}')"><span class="mi">${ic}</span>${renEsc(m)}</button>`).join('')}</div>
          </div>
          <div class="cf-two">
            <div><div class="cf-lbl">Payment Date</div><input class="cf-in" type="date" value="${c.date}" oninput="rcCtx.date=this.value"></div>
            <div><div class="cf-lbl">Transaction / UTR Ref. (Optional)</div><input class="cf-in" value="${renEsc(c.ref)}" placeholder="e.g., 434289105672" oninput="rcCtx.ref=this.value"></div>
          </div>
          ${occ
            ? `<label class="cf-ck"><input type="checkbox" ${c.gate ? 'checked' : ''} onchange="rcCtx.gate=this.checked">Allocate Seat ${renEsc(c.newSeat || '—')} &amp; set Smart Gate access to Active</label>`
            : `<label class="cf-ck"><input type="checkbox" ${c.gate ? 'checked' : ''} onchange="rcCtx.gate=this.checked">Reactivate Seat ${renEsc(r.seat)} &amp; Smart Gate access to Active (auto-lock cancelled)</label>`}
          <label class="cf-ck"><input type="checkbox" ${c.rem ? 'checked' : ''} onchange="rcCtx.rem=this.checked">Clear pending renewal &amp; overdue reminders from queue</label>
          <label class="cf-ck"><input type="checkbox" ${c.wa ? 'checked' : ''} onchange="rcCtx.wa=this.checked">${occ ? `Send payment receipt &amp; new seat ${renEsc(c.newSeat || '—')} confirmation on WhatsApp` : 'Send payment receipt on WhatsApp'}${stu.phone ? ' (' + renEsc(stu.phone) + ')' : ''}</label>`;
        rcTotals();
    }
    async function rcConfirm(andPrint){
        const a = rcAmt(); if (!a) return rcClose();
        const { c, r, stu, owed, late, occ, b } = a;
        if (c.restore && c.rmode === 'hold') return toast('Restore as Extended Hold is not connected yet', 'wn');
        if (!c.date) return toast('Choose a payment date', 'wn');
        if (late > 0) return toast('Late fee cannot be collected here yet. Set it to 0 to continue.', 'wn');
        const alt = !!occ || (!!c.restore && c.newSeat !== r.seat);
        if (alt) { if (!c.newSeat || !rcFree(b, stu.id).includes(c.newSeat)) return toast('Choose an available seat', 'wn'); }
        else if (stu.seat) return toast('This student already has a seat', 'wn');
        if (owed > 0) {
            const remarks = [c.ref ? `UTR ${c.ref}` : '', `Renewal: ${c.anchor === 'fresh' ? 'Fresh Start' : 'Old Cycle'}`, `Seat ${occ ? c.newSeat : r.seat}`].filter(Boolean).join(' | ');
            const res = await apiPost('collect_fee', { student_id: stu.id, amount: owed, mode: c.mode, month: new Date().toLocaleDateString('en-IN', { month: 'long', year: 'numeric' }), payment_discount: 0, paid_date: c.date, remarks });
            if (res.error) return toast(res.error, 'er');
            stu.paidAmt = (+stu.paidAmt || 0) + owed; stu.feeStatus = 'paid';
        }
        if (alt) {
            const res = await apiPost('alloc_seat', { student_id: stu.id, batch_id: r.batchId, seat: c.newSeat });
            if (res.error) return toast(res.error, 'er');
            stu.seat = c.newSeat; stu.batchId = r.batchId;
            if (b) b.occupied = (b.occupied || 0) + 1;
            relPut(relAll().map(q => String(q.id) === String(c.rid) ? { ...q, restored: true } : q));
            renSeatView = null; renSel = stu.id;
            toast(`Seat ${c.newSeat} allocated to ${stu.fname}`, 'ok');
        } else {
            relRestore(c.rid);
            if (!relFind(c.rid)?.restored) return;
        }
        await reloadDB();
        renderRenewal();
        rcClose();
        if (owed > 0 && c.wa) setTimeout(() => waQuick(stu.id, 'fee_receipt'), 600);
        if (andPrint) window.print();
    }

    // ── Release log drawer (image-32) ──
    let ldCtx = null, ldLast = [];
    function ldEvents(r){
        const ev = [];
        ev.push({ k:'rel', at:new Date(r.at), ico:'lock', col:'#dc2626', hl:true,
            title:`Seat Released — ${r.reason || 'Released'}`,
            chips:[[`By ${r.by || 'Admin'}`,'n'], [r.due === 'waive' ? 'Dues waived' : `${renInr(r.dueAmt)} → Due Ledger`,'r'], [r.gate ? 'Gate ON' : 'Gate blocked', r.gate ? 'g' : 'r']].concat(r.wa ? [['WhatsApp sent','b']] : []),
            body:`${renEsc(r.name)} (${renEsc(r.sid)}) · ${renEsc(r.batchName || '')} slot freed`,
            note: r.note || '' });
        (renHist[r.sid] || []).forEach(h => {
            ev.push({ k:'ext', at:new Date(h.created_at || r.at), ico:'schedule', col:'#2563eb', hl:false,
                title:'Extended Hold',
                chips:[[`By ${h.created_by || 'Admin'}`,'n'], [h.gate_access ? 'Gate ON' : 'Gate blocked', h.gate_access ? 'g' : 'r']],
                body:`Hold till ${renEsc(fmtDate(h.hold_until))} · Reason: ${renEsc(h.reason || '—')}`,
                note: h.remarks || '' });
        });
        return ev.sort((a, b) => b.at - a.at);
    }
    function openLogDrawer(id){
        const r = relFind(id);
        if (!r) return toast('Release record not found', 'wn');
        ldCtx = { id, f: 'all', range: 'all' };
        document.getElementById('logDrawer').classList.add('open');
        ldRender();
    }
    function closeLogDrawer(){ document.getElementById('logDrawer')?.classList.remove('open'); ldCtx = null; }
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogDrawer(); });
    function ldSetFilter(f){ if (ldCtx) { ldCtx.f = f; ldRender(); } }
    function ldSetRange(v){ if (ldCtx) { ldCtx.range = v; ldRender(); } }
    function ldExport(){
        if (!ldLast.length) return toast('Nothing to export', 'wn');
        const esc = v => `"${String(v).replace(/"/g, '""')}"`;
        const lines = [['When','Event','Details','Note'].join(',')].concat(ldLast.map(e => [e.at.toISOString(), e.title, e.body.replace(/<[^>]+>/g, ''), e.note].map(esc).join(',')));
        const url = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv' }));
        const a = document.createElement('a'); a.href = url; a.download = 'seat-log.csv'; a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    function ldRender(){
        const c = ldCtx; if (!c) return;
        const r = relFind(c.id); if (!r) return closeLogDrawer();
        const cur = DB.students.find(q => q.id === r.sid) || null;
        const occ = DB.students.find(q => q.id !== r.sid && q.batchId === r.batchId && q.seat && String(q.seat) === String(r.seat)) || null;
        const moved = !!(cur && cur.seat);
        const all = ldEvents(r);
        const cutoff = c.range === '30' ? Date.now() - 30 * 86400000 : 0;
        const inRange = all.filter(e => e.at.getTime() >= cutoff);
        const list = c.f === 'all' ? inRange : inRange.filter(e => e.k === c.f);
        ldLast = list;
        const cnt = k => inRange.filter(e => e.k === k).length;
        const fmtAt = d => d.toLocaleDateString('en-IN', { day:'numeric', month:'short', year:'numeric' }) + ' • ' + d.toLocaleTimeString('en-IN', { hour:'numeric', minute:'2-digit' });
        const occupants = DB.students.filter(q => q.batchId === r.batchId && q.seat && String(q.seat) === String(r.seat)).length;
        const collected = cur ? (+cur.paidAmt || 0) : 0;
        const pending = r.due === 'keep' ? (+r.dueAmt || 0) : 0;
        const flt = (k, lbl, n) => `<button type="button" class="ld-f ${c.f === k ? 'on' : ''}" onclick="ldSetFilter('${k}')">${lbl}<em>${n}</em></button>`;
        const rows = list.map(e => `
            <div class="ld-row">
              <span class="ld-ic" style="color:${e.col};border-color:${e.col};background:${e.col}14"><span class="mi">${e.ico}</span></span>
              <div class="ld-card ${e.hl ? 'hl' : ''}">
                <div class="ld-ct"><b>${e.title}</b><span>${fmtAt(e.at)}</span></div>
                <div class="ld-cc">${e.chips.map(([t, tone]) => `<span class="ld-tag ${tone}">${renEsc(t)}</span>`).join('')}</div>
                <div class="ld-cb">${e.body}</div>
                ${e.note ? `<div class="ld-cn">${renEsc(e.note)}</div>` : ''}
              </div>
            </div>`).join('');
        const primary = occ
            ? `<button type="button" class="btn bp" onclick="closeLogDrawer();viewSeatOf('${occ.id}')">View Seat</button>`
            : `<button type="button" class="btn bp" onclick="closeLogDrawer();relAllocate('${r.id}')">+ Allocate ${renEsc(r.seat)}</button>`;
        const reBtn = (!occ && !moved) ? `<button type="button" class="btn" onclick="closeLogDrawer();openReactivate('${r.id}')">Re-assign</button>` : '';
        const now = new Date().toLocaleTimeString('en-IN', { hour:'numeric', minute:'2-digit' });
        document.getElementById('ldPanel').innerHTML = `
          <div class="ld-hd">
            <div class="ld-top">
              <span class="ld-ib" style="color:#2563eb;background:#eff6ff;border-color:#bfdbfe"><span class="mi">history</span></span>
              <div class="ld-ti"><h3>Seat Allocation &amp; Release Log</h3><p>${renEsc(r.batchName || '')} · Seat ${renEsc(r.seat)} · Full audit trail</p></div>
              <button type="button" class="ld-ib" onclick="window.print()" title="PDF / Print"><span class="mi sm">picture_as_pdf</span></button>
              <button type="button" class="ld-ib ld-x" onclick="closeLogDrawer()" aria-label="Close">×</button>
            </div>
            <div class="ld-chips" style="margin:10px 0 0">
              <span class="ld-tag b">SEAT ${renEsc(r.seat)} · ${renEsc((r.batchName || '').toUpperCase())}</span>
              <span class="ld-tag ${occ ? 'y' : 'g'}">${occ ? 'Occupied' : 'Available · Vacant'}</span>
            </div>
          </div>
          <div class="ld-stats">
            <div class="ld-st"><span>Total Events</span><strong>${all.length}</strong></div>
            <div class="ld-st"><span>Occupants</span><strong>${occupants}</strong></div>
            <div class="ld-st"><span>Total Collected</span><strong>${renInr(collected)}</strong></div>
            <div class="ld-st due"><span>Pending Due</span><strong>${renInr(pending)}</strong></div>
          </div>
          <div class="ld-flt">
            ${flt('all', 'All', inRange.length)}${flt('rel', 'Releases', cnt('rel'))}${flt('ext', 'Extensions', cnt('ext'))}${flt('pay', 'Payments', cnt('pay'))}${flt('sys', 'System', cnt('sys'))}
            <select class="ld-range" onchange="ldSetRange(this.value)"><option value="all" ${c.range === 'all' ? 'selected' : ''}>All Time</option><option value="30" ${c.range === '30' ? 'selected' : ''}>Last 30 days</option></select>
          </div>
          <div class="ld-body">${rows || '<div class="ld-empty">No events for this filter.</div>'}</div>
          <div class="ld-ft">
            <span class="ld-imm"><span class="mi sm">verified_user</span>Immutable log · Synced ${now}</span>
            <div class="ld-fb"><button type="button" class="btn" onclick="ldExport()">Export CSV</button>${reBtn}${primary}</div>
          </div>`;
    }

    // ── Subscription page ──
    function renderSubscription(){
        const el = document.getElementById('subBody'); if (!el) return;
        const batches = DB.batches || [];
        const seatsTotal = batches.reduce((a, b) => a + (+b.total || 0), 0);
        const seatsOcc = batches.reduce((a, b) => a + (+b.occupied || 0), 0);
        const students = (DB.students || []).length;
        const branches = document.querySelectorAll('.sb-br-row').length || 1;
        const meter = (lbl, used, max, unit) => {
            const pct = max ? Math.min(100, Math.round(used / max * 100)) : 0;
            return `<div class="sub-m"><div class="sub-ml"><span>${lbl}</span><strong>${used}${max ? ` / ${max}` : ''} ${unit}</strong></div>${max ? `<div class="sub-bar"><i style="width:${pct}%"></i></div>` : ''}</div>`;
        };
        const tiers = [
            { n:'Starter', p:'₹ —', per:'/ month', f:['Up to 1 branch','Seat & fee management','WhatsApp reminders'], cur:false },
            { n:'Growth', p:'₹ —', per:'/ month', f:['Up to 3 branches','Biometric check-ins','Advanced reports'], cur:false, pop:true },
            { n:'Enterprise', p:'Custom', per:'', f:['Unlimited branches','Priority support','Custom integrations'], cur:false }
        ];
        const tierHtml = tiers.map(t => `
            <div class="sub-tier ${t.pop ? 'pop' : ''}">
              ${t.pop ? '<span class="sub-pop">Most popular</span>' : ''}
              <div class="sub-tn">${t.n}</div>
              <div class="sub-tp">${t.p}<span>${t.per}</span></div>
              <ul>${t.f.map(x => `<li>${x}</li>`).join('')}</ul>
              <button type="button" class="sub-up" onclick="toast('Plan changes will be available once prices are set','wn')">Choose ${t.n}</button>
            </div>`).join('');
        el.innerHTML = `
          <div class="sub-grid">
            <section class="sub-card">
              <h4>Current plan</h4>
              <div class="sub-row"><span>Plan</span><strong>Not configured</strong></div>
              <div class="sub-row"><span>Billing status</span><strong>—</strong></div>
              <div class="sub-row"><span>Next renewal date</span><strong>—</strong></div>
              <div class="sub-row"><span>Amount due</span><strong>₹ —</strong></div>
              <div class="sub-row"><span>Payment method</span><strong>None on file</strong></div>
              <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="btn" onclick="toast('Payment method setup is coming soon','wn')">Add payment method</button>
                <button type="button" class="btn bp" onclick="toast('Renewal will be available once a plan is set','wn')">Renew now</button>
              </div>
            </section>
            <section class="sub-card">
              <h4>Usage</h4>
              ${meter('Seats occupied', seatsOcc, seatsTotal, 'seats')}
              ${meter('Students', students, 0, 'enrolled')}
              ${meter('Batches', batches.length, 0, 'batches')}
              ${meter('Branches', branches, 0, 'branches')}
            </section>
          </div>
          <section class="sub-card" style="margin-top:14px">
            <h4>Plan tiers</h4>
            <div class="sub-tiers">${tierHtml}</div>
            <p style="font-size:11px;color:#94a3b8;margin:10px 0 0">Prices and features are placeholders until the plan details are confirmed.</p>
          </section>
          <section class="sub-card" style="margin-top:14px">
            <h4>Billing history</h4>
            <div class="rw-empty" style="padding:22px 10px">No invoices yet.</div>
          </section>`;
    }

    function relHistory(){ renSeatView = null; renFilter = 'released'; renderRenewal(); }
    function renOpenRelease(id){
        const x = renFind(id); if (!x) return;
        if (!x.s.seat) return toast('This student has no seat to release', 'wn');
        relCtx = { id, reason: REL_REASONS[0], due: 'keep', note: '', gate: true, wa: true };
        renDrawRelease();
        document.getElementById('mRelease').classList.add('open');
    }
    function renRelease(id){ renOpenRelease(id); }
    function relClose(){ document.getElementById('mRelease')?.classList.remove('open'); relCtx = null; }
    function relSetDue(v){ relCtx.due = v; renDrawRelease(); }
    function renDrawRelease(){
        const c = relCtx; if (!c) return;
        const x = renFind(c.id); if (!x) return;
        const s = x.s, st = x.st, owed = Math.max(0, (+s.netFee || 0) - (+s.paidAmt || 0));
        const b = DB.batches.find(q => q.id === s.batchId);
        const g = renGateOf(x);
        document.getElementById('rlChip').textContent = `SEAT ${s.seat} · ${(b ? b.name : 'NO BATCH').toUpperCase()}`;
        document.getElementById('rlTitle').textContent = `Release Seat ${s.seat}?`;
        const stuPill = st.key === 'hold' ? `<span class="rl-pill">Extended Hold · Till ${renEsc(renShort(st.hold.until))}</span>`
            : `<span class="rl-pill n">${renEsc(st.key === 'overdue' ? 'Overdue' : st.key === 'grace' ? 'Grace' : 'Active')}</span>`;
        const opt = (v, t, d) => `<button type="button" class="rl-opt ${c.due === v ? 'on' : ''}" onclick="relSetDue('${v}')"><span class="rl-rd"></span><div><div class="rl-ot">${t}</div><div class="rl-od">${d}</div></div></button>`;
        document.getElementById('rlBody').innerHTML = `
          <div class="rl-stu">
            <div class="rl-stu-top">
              <div style="display:flex;gap:10px;align-items:center;min-width:0">${renAvatar(s)}<div style="min-width:0"><div class="rw-nm">${renEsc(s.fname)} ${renEsc(s.lname)}</div><div class="rw-sub">${renEsc(s.id)} · ${renEsc(s.phone || '—')}</div></div></div>
              ${stuPill}
            </div>
            <div class="rl-grid">
              <div><div class="rl-k">Pending Due</div><div class="rl-v">${renInr(owed)}</div></div>
              <div><div class="rl-k">Last Paid</div><div class="rl-v">${renEsc(renCycleTxt(s.dueDate))}</div></div>
              <div><div class="rl-k">Smart Gate</div><div class="rl-v" style="color:#dc2626">${g === 'allowed' ? 'ON' : 'OFF'} → Blocked</div></div>
            </div>
          </div>
          <div>
            <div class="rl-lbl">Release Reason <span style="color:#dc2626">*</span></div>
            <select class="rl-sel" onchange="relCtx.reason=this.value">${REL_REASONS.map(r => `<option ${c.reason === r ? 'selected' : ''}>${renEsc(r)}</option>`).join('')}</select>
          </div>
          <div>
            <div class="rl-lbl">Pending Due (${renInr(owed)}) Action <span style="color:#dc2626">*</span></div>
            <div class="rl-opts">${opt('keep', 'Keep in Due Ledger', `Track ${renInr(owed)} for future recovery`)}${opt('waive', 'Waive / Write Off', `Close pending ${renInr(owed)} balance`)}</div>
          </div>
          <div>
            <div class="rl-lbl">Internal Note / Remarks</div>
            <input class="rl-in" value="${renEsc(c.note)}" placeholder="Reason in your own words (optional)" oninput="relCtx.note=this.value">
          </div>
          <label class="rl-ck"><input type="checkbox" ${c.gate ? 'checked' : ''} onchange="relCtx.gate=this.checked">Block Smart Gate / Biometric access immediately</label>
          <label class="rl-ck"><input type="checkbox" ${c.wa ? 'checked' : ''} onchange="relCtx.wa=this.checked">Send seat release confirmation on WhatsApp${s.phone ? ' (' + renEsc(s.phone) + ')' : ''}</label>
          <div class="rl-warn"><span class="mi sm">info</span><div><b>Batch-safe release:</b> Only the ${renEsc(b ? b.name : '')} slot of Seat ${renEsc(s.seat)} will be freed. Full history stays saved in Released Log.</div></div>`;
    }
    async function renConfirmRelease(){
        const c = relCtx; if (!c) return;
        const x = renFind(c.id); if (!x) return;
        const s = x.s, st = x.st;
        if (!s.seat) return toast('This student has no seat to release', 'wn');
        if (!c.reason) return toast('Choose a release reason', 'wn');
        const owed = Math.max(0, (+s.netFee || 0) - (+s.paidAmt || 0));
        const b = DB.batches.find(q => q.id === s.batchId);
        const due = renDayOf(s.dueDate);
        const rec = {
            id: Date.now(), seat: s.seat, batchId: s.batchId, batchName: b ? b.name : '', sid: s.id,
            name: `${s.fname} ${s.lname}`, phone: s.phone || '', reason: c.reason, due: c.due,
            dueAmt: owed, note: c.note.trim(), gate: !!c.gate, wa: !!c.wa, at: new Date().toISOString(),
            by: <?= json_encode($staffName) ?>, cycle: renCycleTxt(s.dueDate),
            graceTxt: due ? `${renShort(renAddDays(due, 1))} – ${renShort(renAddDays(due, REN_GRACE_DAYS))}` : '—',
            hadHold: st.key === 'hold', holdUntil: st.key === 'hold' ? renIso(st.hold.until) : '', restored: false
        };
        // WhatsApp must open synchronously from this click (pop-up blockers)
        const wa = rec.wa && s.phone ? window.open('', '_blank') : null;
        if (wa) {
            const p = String(s.phone).replace(/\D/g, '');
            const msg = `Dear ${s.fname}, your seat ${s.seat} (${rec.batchName}) has been released. Pending dues: ${renInr(owed)}.`;
            wa.location.href = `https://wa.me/${p.length === 10 ? '91' + p : p}?text=${encodeURIComponent(msg)}`;
        }
        const freed = await deallocSeat(c.id);   // saves to server first; frees seat and clears hold
        if (!freed) return;
        relPut([...relAll(), rec]);
        relClose();
        renSeatView = rec.id; renSel = null;
        renderRenewal();
        toast(`Seat ${rec.seat} released`, 'ok');
    }
    function relRestore(id){
        const r = relFind(id); if (!r) return;
        const stu = DB.students.find(q => q.id === r.sid); if (!stu) return toast('Student not found', 'er');
        const owed = Math.max(0, (+stu.netFee || 0) - (+stu.paidAmt || 0));
        if (owed > 0) return toast(`Clear ${renInr(owed)} before restoring the seat`, 'wn');
        if (stu.seat) return toast('This student already has a seat', 'wn');
        const b = DB.batches.find(q => q.id === r.batchId); if (!b) return toast('Batch not found', 'er');
        stu.seat = r.seat; stu.batchId = r.batchId; b.occupied = (b.occupied || 0) + 1;
        apiPost('alloc_seat',{student_id:stu.id,batch_id:r.batchId,seat:r.seat}).catch(()=>{});
        relPut(relAll().map(q => String(q.id) === String(id) ? { ...q, restored: true } : q));
        renSeatView = null; renSel = stu.id;
        toast(`Seat ${r.seat} restored to ${stu.fname}`, 'ok');
        renderRenewal();
    }
    function relViewHtml(id){
        const r = relFind(id);
        if (!r) { renSeatView = null; return '<div class="rw-empty">Select a student from the queue or the seat layout.</div>'; }
        const TONE = '#16a34a', rel = new Date(r.at);
        const relDate = rel.toLocaleDateString('en-IN', { day:'numeric', month:'short' });
        const relTime = rel.toLocaleTimeString('en-IN', { hour:'numeric', minute:'2-digit' });
        const stu = DB.students.find(q => q.id === r.sid);
        const owed = stu ? Math.max(0, (+stu.netFee || 0) - (+stu.paidAmt || 0)) : r.dueAmt;
        const restorable = !!stu && !stu.seat && owed <= 0 && !r.restored;
        const first = String(r.name).split(' ')[0];
        const nodes = [
            { t:'Active / Paid', d: r.cycle, c:'#16a34a' },
            { t:'Grace · Locked', d: r.graceTxt, c:'#f59e0b' },
            { t:'Extended Hold', d: r.hadHold ? `Ended ${renShort(renDayOf(r.holdUntil))}` : 'Not used', c:'#2563eb' },
            { t:'Released / Vacant', d: `${relDate} · ${relTime}`, c:'#0d9488' }
        ];
        const tl = nodes.map(n => `<div class="rd-node solid" style="--seg:${n.c}"><span class="rd-c" style="--c:${n.c}"><span class="mi">check</span></span><div class="rd-nt" style="color:${n.c}">${renEsc(n.t)}</div><div class="rd-nd">${renEsc(n.d)}</div></div>`).join('');
        return `
          <div class="rd">
            <div class="rd-hd"><div class="rd-title">Seat ${renEsc(r.seat)} · ${renEsc(r.batchName)}</div><span class="rd-pill g">Available · Vacant</span></div>
            <div class="rv-ready"><span class="rv-ri"><span class="mi">chair</span></span><div><div class="rv-rt">Ready for New Admission</div><div class="rv-rs">${renEsc(r.batchName)} slot freed on ${renEsc(relDate)}. Other batches are unaffected.</div></div></div>
            <div><div class="rd-sec">Completed Lifecycle (Last Cycle)</div><div class="rd-tl">${tl}</div></div>
            <div><div class="rd-sec">Last Occupant (History Saved)</div>
              <div class="rd-card">
                <div class="rd-stu" style="margin-bottom:10px">${renAvatar({ fname: String(r.name).split(' ')[0], lname: String(r.name).split(' ').slice(1).join(' '), color: '#64748b' }, 'rd-av')}<div style="min-width:0"><div class="rd-stu-nm">${renEsc(r.name)}</div><div class="rd-stu-sub">${renEsc(r.sid)}${r.phone ? ' · ' + renEsc(r.phone) : ''}</div></div></div>
                <div class="rd-row"><span>Release Reason</span><strong>${renEsc(r.reason)}</strong></div>
                <div class="rd-row"><span>Pending Due</span><strong>${renInr(r.dueAmt)} (${r.due === 'keep' ? 'in Due Ledger' : 'waived'})</strong></div>
                <div class="rd-row"><span>Smart Gate</span><strong>${r.gate ? 'Blocked immediately' : 'Not changed'}</strong></div>
                <div class="rd-row"><span>Released By</span><strong>${renEsc(r.by)} · ${renEsc(relTime)}</strong></div>
              </div>
            </div>
            <button type="button" class="rw-btn pri wide" onclick="relAllocate('${r.id}')"><span class="mi sm">add</span> Allocate Seat ${renEsc(r.seat)}</button>
            <button type="button" class="rw-btn wide" onclick="openRestore('${r.id}')"><span class="mi sm">restore</span> Restore to ${renEsc(first)} (if paid)</button>
            <div style="text-align:center"><button type="button" class="rv-link" onclick="relHistory()">View Full Seat History</button></div>
          </div>`;
    }
    // Entrance motion plays once each time the renewals page opens, never on row clicks.
    (function renEnterWatch(){
        const pg = document.getElementById('page-renewal'); if (!pg) return;
        let was = false, t = null;
        new MutationObserver(() => {
            const now = pg.classList.contains('active');
            if (now && !was) {
                pg.classList.add('rw-enter'); clearTimeout(t);
                t = setTimeout(() => pg.classList.remove('rw-enter'), 1500);
            }
            was = now;
        }).observe(pg, { attributes: true, attributeFilter: ['class'] });
    })();
    function renderRenewal() {
        renDraw();
        if (renFetchingHolds) return;
        renFetchingHolds = true;
        apiGet('get_seat_holds')
            .then(r => {
                renHolds = {}; renHist = {};
                (r.holds || []).forEach(h => { renHolds[h.student_id] = h; });
                (r.history || []).forEach(h => { (renHist[h.student_id] = renHist[h.student_id] || []).push(h); });
            })
            .catch(() => {})
            .finally(() => { renFetchingHolds = false; renDraw(); });
    }

    // Gate decision: allowed / locked / blocked
    function renGateOf(x){
        if (x.st.key === 'overdue') return 'blocked';
        if (x.st.key === 'grace')   return 'locked';
        if (x.st.key === 'hold')    return x.st.hold.gate_access ? 'allowed' : 'locked';
        return 'allowed';
    }

    // Gate status: a policy view of who may enter today, based on membership dates and holds.
    function renderRwGate(rows) {
        const el = document.getElementById('rwGate');
        const seated = renSorted(rows).filter(x => x.s.seat);
        const n = k => seated.filter(x => renGateOf(x) === k).length;
        const today = new Date(); today.setHours(0,0,0,0);
        // Status pill + gate pill per student
        const view = x => {
            const k = x.st.key;
            if (k === 'hold') return x.st.hold.gate_access
                ? { st: ['Extended Hold', 'b'], gate: ['Gate ON', 'g'] }
                : { st: ['Extended Hold', 'b'], gate: ['Gate Blocked', 'y'] };
            if (k === 'overdue') return { st: ['Overdue', 'r'], gate: ['Gate Blocked', 'r'] };
            if (k === 'grace')   return { st: ['Grace · Locked', 'y'], gate: ['Gate Locked', 'y'] };
            return { st: [k === 'paid' ? 'Active · Paid' : 'Active · Pending', 'g'], gate: ['Gate ON', 'g'] };
        };
        const gpg = pgSlice('gate', seated);
        const body = gpg.items.map(x => {
            const v = view(x), b = DB.batches.find(q => q.id === x.s.batchId);
            const until = x.st.key === 'hold' ? x.st.hold.until : x.st.due;
            const extra = x.st.key === 'hold' && x.st.due ? Math.round((x.st.hold.until - x.st.due) / REN_DAY_MS) : null;
            const untilTxt = until ? `${renEsc(fmtDate(renIso(until)))}${extra !== null ? ` <span class="rw-sub" style="display:inline">(+${extra} days)</span>` : ''}` : '—';
            return `<tr class="row" onclick="renSelect('${x.s.id}')">
                <td><span class="rw-nm">${renSeatTxt(x.s)}</span></td>
                <td><div class="rw-who">${renAvatar(x.s)}<div style="min-width:0"><div class="rw-nm">${renEsc(x.s.fname)} ${renEsc(x.s.lname)}</div><div class="rw-sub">${renEsc(b ? b.name : 'No batch')}${x.s.phone ? ' · ' + renEsc(x.s.phone) : ''}</div></div></div></td>
                <td><div class="rw-nm">${untilTxt}</div></td>
                <td><div class="rw-act"><span class="rw-pill ${v.st[1]}">${renEsc(v.st[0])}</span><span class="rw-pill ${v.gate[1]}">${renEsc(v.gate[0])}</span></div></td></tr>`;
        }).join('');
        el.innerHTML = `
          <div class="rw-hd"><div class="rw-t">Gate Status</div><span class="rw-kpi-note">Based on membership dates and holds</span></div>
          <div class="rw-tabs">
            <span class="rw-pill g">Gate ON ${n('allowed')}</span><span class="rw-pill y">Locked ${n('locked')}</span><span class="rw-pill r">Blocked ${n('blocked')}</span><span class="rw-pill n">No seat ${rows.length - seated.length}</span>
          </div>
          <div class="rw-table-wrap"><table class="rw-table">
            <thead><tr><th>Seat</th><th>Student</th><th>Hold until</th><th>Gate &amp; status</th></tr></thead>
            <tbody>${body || `<tr><td colspan="4"><div class="rw-empty">No seated students yet.</div></td></tr>`}</tbody>
          </table></div>
          ${pgBar('gate', gpg)}
          <div class="rw-foot">A status view. The QR scanner records attendance and does not check fees yet.</div>`;
    }

    // ── Top toast (hold saved) ──
    function renHoldToast(title, sid, until, gate, waName) {
        const x = renFind(sid); const seat = x?.s.seat || '';
        const body = `Reserved until ${fmtDate(until)} · Temp gate access ${gate ? 'ON' : 'OFF'}${waName ? ' · WhatsApp opened for ' + waName : ''}`;
        let box = document.getElementById('rwTopToast');
        if (!box) { box = document.createElement('div'); box.id = 'rwTopToast'; document.body.appendChild(box); }
        box.innerHTML = `<div class="rwt-card" role="status">
            <span class="rwt-ic"><span class="mi">check</span></span>
            <div style="flex:1;min-width:0"><div class="rwt-t">${renEsc(title)} — Seat ${renEsc(seat || '—')}</div><div class="rwt-b">${renEsc(body)}</div></div>
            <button type="button" class="rwt-x" aria-label="Close" onclick="document.getElementById('rwTopToast').innerHTML=''">×</button></div>`;
        clearTimeout(box._t);
        box._t = setTimeout(() => { box.innerHTML = ''; }, 5200);
    }

    // Seat tile click: held seats open "Manage extended hold", others select the student.
    function renSeatClick(id) {
        const x = renFind(id);
        if (x && x.st.key === 'hold') renOpenManage(id); else renSelect(id);
    }

    // ── Manage Extended Hold modal (existing hold) ──
    let manageCtx = null;
    function renOpenManage(id) {
        const x = renFind(id), h = renHolds[id];
        if (!x) return;
        if (!h) return renOpenHold(id);
        manageCtx = { id, date: h.hold_until, pick: 'keep', gate: +h.gate_access, reason: h.reason || REN_REASONS[0], note: '', notify: true };
        document.getElementById('mManage').classList.add('open');
        renDrawManage();
    }

    function renDrawManage() {
        const c = manageCtx; if (!c) return;
        const x = renFind(c.id); if (!x) return;
        const s = x.s, h = renHolds[c.id] || {}, b = DB.batches.find(q => q.id === s.batchId);
        const seat = s.seat || '';
        const today = new Date(); today.setHours(0,0,0,0);
        const hist = (renHist[c.id] && renHist[c.id].length) ? renHist[c.id] : (h.hold_until ? [h] : []);
        const cur = renDayOf(h.hold_until);
        const until = renDayOf(c.date);
        const left = until ? Math.max(0, Math.round((until - today) / REN_DAY_MS)) : 0;
        const keepDate = h.hold_until;
        const plus2 = renIso(renAddDays(cur || today, 2));

        document.getElementById('mgSeatChip').textContent = `SEAT ${seat || '—'} · ${(b ? b.name : 'No batch').toUpperCase()}`;
        document.getElementById('mgExt').textContent = `Extension ${hist.length} used`;
        document.getElementById('mgBody').innerHTML = `
          <div class="hd-card" style="justify-content:space-between">
            <div style="display:flex;gap:12px;align-items:center;min-width:0">${renAvatar(s, 'hd-av')}
              <div style="min-width:0"><div class="rw-dh-nm">${renEsc(s.fname)} ${renEsc(s.lname)}</div>
              <div class="rw-dh-sub">${renEsc(b ? b.name : 'No batch')} · ${renInr(s.netFee)}/mo · ${renEsc(s.phone || '—')}</div></div></div>
            <span class="rw-pill b" style="white-space:nowrap">Currently held till ${renShort(cur)}</span>
          </div>
          <div class="hd-lbl" style="margin-top:4px">Extension history</div>
          <div class="mg-hist">${hist.length ? hist.map((e, i) => {
                const prev = i + 1 < hist.length ? hist[i + 1].hold_until : s.dueDate;
                const n = Math.round((renDayOf(e.hold_until) - renDayOf(prev)) / REN_DAY_MS);
                const when = e.created_at ? new Date(String(e.created_at).replace(' ', 'T')).toLocaleString('en-IN', { day:'numeric', month:'short', year:'numeric', hour:'numeric', minute:'2-digit' }) : '';
                return `<div class="mg-h"><span class="mg-dot"></span><div>
                    <div class="mg-ht">#${hist.length - i} · ${renEsc(when)} by ${renEsc(e.created_by || 'Admin')}</div>
                    <div class="mg-hd">${renShort(renDayOf(prev))} → ${renShort(renDayOf(e.hold_until))} (${n >= 0 ? '+' : ''}${n} days) · Reason: ${renEsc(e.reason || '—')}</div>
                    <div class="mg-hg">Gate ${e.gate_access ? 'ON' : 'OFF'}${e.remarks ? ' · ' + renEsc(e.remarks) : ''}</div></div></div>`;
              }).join('') : '<div class="rw-empty" style="padding:12px">No extensions recorded yet.</div>'}</div>

          <div class="hd-lbl">Update hold until date</div>
          <div class="hd-chips">
            <button type="button" class="rw-hchip ${c.pick === 'keep' ? 'on' : ''}" onclick="renManagePick('keep')">${c.pick === 'keep' ? '<span class="mi sm">check</span>' : ''}Keep ${renShort(cur)}</button>
            <button type="button" class="rw-hchip ${c.pick === 2 ? 'on' : ''}" onclick="renManagePick(2)">${c.pick === 2 ? '<span class="mi sm">check</span>' : ''}+2 Days <small>(${renShort(renDayOf(plus2))})</small></button>
            <button type="button" class="rw-hchip ${c.pick === 'custom' ? 'on' : ''}" onclick="renManagePick('custom')">${c.pick === 'custom' ? '<span class="mi sm">check</span>' : ''}Custom date</button>
          </div>
          <input type="date" class="hd-input" id="mgDate" style="margin-top:8px;max-width:220px;width:100%" value="${c.date}" min="${renIso(renAddDays(today, 1))}" max="${renIso(renAddDays(today, REN_HOLD_MAX_DAYS))}" onchange="renManageDate(this.value)">
          <div class="hd-note">${left} day${left === 1 ? '' : 's'} left on this hold.</div>

          <div class="hd-lbl">Temporary smart gate access</div>
          <div class="hd-gate">
            <div class="hd-opt ${c.gate ? 'on' : ''}" onclick="renManageGate(1)"><span class="dot"></span><div style="flex:1"><b>Allow gate access</b><span>Temp entry ON till new date</span></div><span class="mi" style="color:#16a34a">door_front</span></div>
            <div class="hd-opt ${!c.gate ? 'on' : ''}" onclick="renManageGate(0)"><span class="dot"></span><div style="flex:1"><b>Keep gate blocked</b><span>Blocks entry until paid</span></div><span class="mi" style="color:#64748b">lock</span></div>
          </div>

          <div class="hd-lbl">Reason / update note</div>
          <input class="hd-input" value="${renEsc(c.note)}" placeholder="${renEsc(c.reason)}" oninput="manageCtx.note=this.value">

          <label class="hd-notify" style="margin-top:14px"><input type="checkbox" ${c.notify ? 'checked' : ''} onchange="manageCtx.notify=this.checked" style="margin-top:2px">
            <div>Notify ${renEsc(s.fname)} on WhatsApp about updated hold date
              <small>${seat ? 'Seat ' + renEsc(seat) + ' · ' : ''}Hold until ${renEsc(fmtDate(c.date))}</small></div></label>`;
    }

    function renManagePick(v) {
        const c = manageCtx; const h = renHolds[c.id] || {};
        const cur = renDayOf(h.hold_until) || new Date();
        c.pick = v;
        if (v === 'keep') c.date = h.hold_until;
        else if (v === 'custom') { renDrawManage(); setTimeout(() => document.getElementById('mgDate')?.focus(), 0); return; }
        else c.date = renIso(renAddDays(cur, v));
        renDrawManage();
    }
    function renManageDate(v) {
        const c = manageCtx; const h = renHolds[c.id] || {};
        c.date = v;
        c.pick = v === h.hold_until ? 'keep' : 'custom';
        renDrawManage();
    }
    function renManageGate(v) { manageCtx.gate = v; renDrawManage(); }

    async function renManageSave() {
        const c = manageCtx; if (!c) return;
        const x = renFind(c.id); if (!x) return;
        const s = x.s, h = renHolds[c.id] || {};
        const today = new Date(); today.setHours(0,0,0,0);
        const d = renDayOf(c.date);
        const n = d ? Math.round((d - today) / REN_DAY_MS) : 0;
        if (n < 1) return toast('Choose a date after today', 'wn');
        if (n > REN_HOLD_MAX_DAYS) return toast(`A hold can be extended up to ${REN_HOLD_MAX_DAYS} days`, 'wn');
        const reason = c.note.trim() || h.reason || REN_REASONS[0];
        const waWin = (c.notify && s.phone) ? window.open('', '_blank') : null;
        try {
            const r = await apiPost('extend_hold', { student_id: c.id, hold_until: c.date, gate_access: c.gate, reason, remarks: c.note.trim() });
            if (r && r.error) throw new Error(r.error);
            renHolds[c.id] = { student_id: c.id, hold_until: c.date, gate_access: c.gate, reason, remarks: c.note.trim() };
            (renHist[c.id] = renHist[c.id] || []).unshift({ student_id: c.id, hold_until: c.date, gate_access: c.gate, reason, remarks: c.note.trim(), created_by: 'Admin', created_at: new Date().toISOString().slice(0,19).replace('T',' ') });
            auditLog('hold_extend', `Updated seat hold for <strong>${renEsc(s.fname)} ${renEsc(s.lname)}</strong> to <strong>${renEsc(fmtDate(c.date))}</strong> (${c.gate ? 'gate open' : 'gate blocked'})`);
            if (waWin) {
                const p = String(s.phone).replace(/\D/g, '');
                const msg = `Your hold on Seat ${s.seat || ''} has been updated to ${fmtDate(c.date)}. Please clear pending dues by then.`;
                waWin.location.href = `https://wa.me/${p.length === 10 ? '91' + p : p}?text=${encodeURIComponent(msg)}`;
            }
            closeM('mManage');
            renHoldToast('Hold Updated', c.id, c.date, c.gate, c.notify && s.phone ? s.fname + ' ' + s.lname : '');
            manageCtx = null;
            renderRenewal();
        } catch (e) {
            if (waWin) waWin.close();
            toast('Could not update the hold: ' + e.message, 'er');
        }
    }

    async function renManageCancel() {
        const c = manageCtx; if (!c) return;
        const x = renFind(c.id); if (!x) return;
        if (!confirm(`Cancel the extension for ${x.s.fname} ${x.s.lname}? The seat goes back to ${x.st.late > REN_GRACE_DAYS ? 'Overdue' : 'Grace'} status.`)) return;
        try {
            const r = await apiPost('clear_hold', { student_id: c.id });
            if (r && r.error) throw new Error(r.error);
            auditLog('hold_cancel', `Cancelled seat hold for <strong>${renEsc(x.s.fname)} ${renEsc(x.s.lname)}</strong>`);
            delete renHolds[c.id];
            closeM('mManage');
            manageCtx = null;
            toast('Extension cancelled', 'wn');
            renderRenewal();
        } catch (e) {
            toast('Could not cancel: ' + e.message, 'er');
        }
    }

    // ── Three-dot menu (one fixed panel, so table scrolling never clips it) ──
    function renOpenMenu(ev, id) {
        ev.stopPropagation();
        const x = renFind(id); if (!x) return;
        const m = document.getElementById('rwMenu');
        const late = ['grace', 'overdue', 'hold'].includes(x.st.key);
        const items = [];
        if (late) items.push(['hold', 'schedule', 'Extend / modify hold', '']);
        items.push(['renew', 'autorenew', 'Renew membership', '']);
        items.push(['remind', 'chat', 'Send WhatsApp reminder', '']);
        if (x.s.seat) items.push(['release', 'event_busy', 'Release seat', 'dng']);
        m.innerHTML = items.map(([act, ic, lbl, d]) =>
            `<button type="button" class="rw-mi ${d}" onclick="renMenuDo('${act}','${id}')"><span class="mi sm">${ic}</span>${lbl}</button>`).join('');
        m.classList.add('open');
        const r = ev.currentTarget.getBoundingClientRect();
        const mh = m.offsetHeight, mw = m.offsetWidth;
        let top = r.bottom + 6;
        if (top + mh > window.innerHeight - 8) top = Math.max(8, r.top - mh - 6);
        m.style.top = top + 'px';
        m.style.left = Math.max(8, Math.min(r.right - mw, window.innerWidth - mw - 8)) + 'px';
    }
    function renCloseMenu(){ document.getElementById('rwMenu')?.classList.remove('open'); }
    function renMenuDo(act, id) {
        renCloseMenu();
        if (act === 'hold')    renOpenHold(id);
        else if (act === 'renew')   openRenewModal(id);
        else if (act === 'remind')  waQuick(id, 'fee_due');
        else if (act === 'release') renRelease(id);
    }
    document.addEventListener('click', e => { if (!e.target.closest('#rwMenu') && !e.target.closest('.rw-more')) renCloseMenu(); });
    window.addEventListener('scroll', renCloseMenu, true);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') renCloseMenu(); });

    // ── Extend / modify hold modal (same layout as the reference) ──
    function renOpenHold(id) {
        const x = renFind(id); if (!x) return;
        const h = renHolds[id];
        const today = new Date(); today.setHours(0,0,0,0);
        holdCtx = {
            id,
            days: 3,
            date: h ? h.hold_until : renIso(renAddDays(today, 3)),
            gate: h ? +h.gate_access : 0,
            reason: h ? h.reason : REN_REASONS[0],
            remarks: h ? (h.remarks || '') : '',
            notify: true
        };
        if (h) {
            const n = Math.round((renDayOf(h.hold_until) - today) / REN_DAY_MS);
            holdCtx.days = [2, 3, 5].includes(n) ? n : null;
        }
        document.getElementById('mHold').classList.add('open');
        renDrawHold();
    }

    function renDrawHold() {
        const c = holdCtx; if (!c) return;
        const x = renFind(c.id); if (!x) return;
        const s = x.s, b = DB.batches.find(q => q.id === s.batchId);
        const seat = s.seat || '';
        const today = new Date(); today.setHours(0,0,0,0);
        const until = renDayOf(c.date);
        const extra = until ? Math.max(0, Math.round((until - today) / REN_DAY_MS)) : 0;
        const late = x.st.late;
        const isCustom = c.days === null;
        document.getElementById('hdSeatChip').textContent = `Seat ${seat || '—'} · ${(b ? b.name : 'No batch').toUpperCase()}`;

        const chip = n => `<button type="button" class="rw-hchip ${c.days === n ? 'on' : ''}" onclick="renHoldPick(${n})">${c.days === n ? '<span class="mi sm">check</span>' : ''}+${n} Days <small>(${renShort(renAddDays(today, n))})</small></button>`;
        let badge, badgeCls;
        if (x.st.key === 'hold')        { badge = `Hold till ${renShort(x.st.hold.until)}`; badgeCls = 'v'; }
        else if (x.st.key === 'overdue'){ badge = `Overdue Hold · ${late} Days Past Due`; badgeCls = 'r'; }
        else                            { badge = `Grace · ${late} Day${late === 1 ? '' : 's'} Late`; badgeCls = 'y'; }
        const reasons = REN_REASONS.includes(c.reason) ? REN_REASONS : [c.reason, ...REN_REASONS];

        document.getElementById('hdBody').innerHTML = `
          <div class="hd-card">
            ${renAvatar(s, 'hd-av')}
            <div style="flex:1;min-width:0"><div class="rw-dh-nm">${renEsc(s.fname)} ${renEsc(s.lname)}</div><div class="rw-dh-sub">${renEsc(b ? b.name : 'No batch')} · Seat ${renEsc(seat || '—')}</div></div>
            <span class="rw-pill ${badgeCls}">${renEsc(badge)}</span>
          </div>
          <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:11.5px;color:#475569">
            <span>Original due date: <b>${renEsc(fmtDate(s.dueDate))}</b></span>
            <span>Fee: <b>${renInr(s.netFee)}/mo</b></span>
            <span>Phone: <b>${renEsc(s.phone || '—')}</b></span>
          </div>
          <div class="hd-lbl">Extend hold until <b>*</b></div>
          <div class="hd-chips">${[2, 3, 5].map(chip).join('')}<button type="button" class="rw-hchip ${isCustom ? 'on' : ''}" onclick="renHoldCustom()">${isCustom ? '<span class="mi sm">check</span>' : ''}Custom date</button></div>
          <input type="date" class="hd-input" id="hdDate" style="margin-top:8px" value="${c.date}" min="${renIso(renAddDays(today, 1))}" max="${renIso(renAddDays(today, REN_HOLD_MAX_DAYS))}" onchange="renHoldDate(this.value)">
          <div class="hd-note">Soft hold extended by ${extra} additional day${extra === 1 ? '' : 's'}.</div>
          <div class="hd-lbl">Temporary smart gate access <b>*</b></div>
          <div class="hd-gate">
            <div class="hd-opt ${c.gate ? 'on' : ''}" onclick="renHoldGate(1)"><span class="dot"></span><div><b>Allow gate access during extension</b><span>Temporary entry allowed until ${renEsc(renShort(until))}. Auto-locks if unpaid after extension.</span></div></div>
            <div class="hd-opt ${!c.gate ? 'on' : ''}" onclick="renHoldGate(0)"><span class="dot"></span><div><b>Keep gate blocked (default)</b><span>Keep attendance and turnstile gates locked until payment is completed.</span></div></div>
          </div>
          <div class="hd-lbl">Reason for extension <b>*</b></div>
          <select class="hd-input" onchange="holdCtx.reason=this.value">${reasons.map(r => `<option ${r === c.reason ? 'selected' : ''}>${renEsc(r)}</option>`).join('')}</select>
          <div class="hd-lbl">Remarks / notes</div>
          <input class="hd-input" value="${renEsc(c.remarks)}" placeholder="Add a note for the record" oninput="holdCtx.remarks=this.value">
          <label class="hd-notify" style="margin-top:14px"><input type="checkbox" ${c.notify ? 'checked' : ''} onchange="holdCtx.notify=this.checked" style="margin-top:2px">
            <div>Send WhatsApp update to student (${renEsc(s.phone || 'no phone on file')})
              <small>Notification: "Your hold on Seat ${renEsc(seat || '—')} has been extended to ${renEsc(fmtDate(c.date))}. Please clear pending dues by then."</small></div></label>`;
    }

    function renHoldPick(n) {
        const today = new Date(); today.setHours(0,0,0,0);
        holdCtx.days = n; holdCtx.date = renIso(renAddDays(today, n)); renDrawHold();
    }
    function renHoldCustom() {
        holdCtx.days = null; renDrawHold();
        setTimeout(() => document.getElementById('hdDate')?.focus(), 0);
    }
    function renHoldDate(v) {
        const today = new Date(); today.setHours(0,0,0,0);
        const d = renDayOf(v);
        const n = d ? Math.round((d - today) / REN_DAY_MS) : null;
        holdCtx.date = v; holdCtx.days = [2, 3, 5].includes(n) ? n : null;
        renDrawHold();
    }
    function renHoldGate(v) { holdCtx.gate = v; renDrawHold(); }

    async function renConfirmHold() {
        const c = holdCtx; if (!c) return;
        const x = renFind(c.id); if (!x) return;
        const s = x.s, seat = s.seat || '';
        const today = new Date(); today.setHours(0,0,0,0);
        const d = renDayOf(c.date);
        if (!d) return toast('Pick a valid date', 'wn');
        const n = Math.round((d - today) / REN_DAY_MS);
        if (n < 1) return toast('Choose a date after today', 'wn');
        if (n > REN_HOLD_MAX_DAYS) return toast(`A hold can be extended up to ${REN_HOLD_MAX_DAYS} days`, 'wn');
        if (!c.reason) return toast('Choose a reason', 'wn');

        const msg = `Your hold on Seat ${seat || '—'} has been extended to ${fmtDate(c.date)}. Please clear pending dues by then.`;
        const btn = document.getElementById('hdConfirm');
        btn.disabled = true;
        // Open the WhatsApp tab now, while the click still counts as a user action (pop-up blockers).
        const waWin = (c.notify && s.phone) ? window.open('', '_blank') : null;
        try {
            const r = await apiPost('extend_hold', { student_id: c.id, hold_until: c.date, gate_access: c.gate, reason: c.reason, remarks: c.remarks });
            if (r && r.error) throw new Error(r.error);
            renHolds[c.id] = { student_id: c.id, hold_until: c.date, gate_access: c.gate, reason: c.reason, remarks: c.remarks };
            (renHist[c.id] = renHist[c.id] || []).unshift({ student_id: c.id, hold_until: c.date, gate_access: c.gate, reason: c.reason, remarks: c.remarks, created_by: 'Admin', created_at: new Date().toISOString().slice(0,19).replace('T',' ') });
            auditLog('hold_extend', `Extended seat hold for <strong>${renEsc(s.fname)} ${renEsc(s.lname)}</strong> to <strong>${renEsc(fmtDate(c.date))}</strong> (${c.gate ? 'gate open' : 'gate blocked'})`);
            if (waWin) {
                const p = String(s.phone).replace(/\D/g, '');
                waWin.location.href = `https://wa.me/${p.length === 10 ? '91' + p : p}?text=${encodeURIComponent(msg)}`;
            }
            holdCtx = null;
            closeM('mHold');
            renHoldToast('Hold Extended', c.id, c.date, c.gate, c.notify && s.phone ? s.fname + ' ' + s.lname : '');
            renDraw();
        } catch (e) {
            if (waWin) waWin.close();
            toast('Could not save the hold: ' + e.message, 'er');
        } finally {
            btn.disabled = false;
        }
    }

    function renderRwDetail(rows) {
        const el = document.getElementById('rwDetail');
        if (renSeatView) { el.innerHTML = relViewHtml(renSeatView); return; }
        if (!renSel || !rows.find(x => x.s.id === renSel)) renSel = renSorted(rows)[0]?.s.id || null;
        const cur = rows.find(x => x.s.id === renSel);
        if (!cur) { el.innerHTML = '<div class="rw-hd"><div class="rw-t">Seat detail</div></div><div class="rw-empty">Select a student from the queue or the seat layout.</div>'; return; }

        const s = cur.s, st = cur.st, k = st.key;
        const b = DB.batches.find(q => q.id === s.batchId);
        const seat = s.seat || '';
        const today = new Date(); today.setHours(0,0,0,0);
        const owed = Math.max(0, (+s.netFee || 0) - (+s.paidAmt || 0));
        const base = st.due && st.due > today ? new Date(st.due) : new Date(today);
        const nextDue = new Date(base); nextDue.setMonth(nextDue.getMonth() + 1);
        const nextDueTxt = nextDue.toLocaleDateString('en-IN', { day:'numeric', month:'short', year:'numeric' });
        const TONE = { g:'#16a34a', y:'#f59e0b', r:'#dc2626', b:'#2563eb', n:'#cbd5e1' };
        const stLbl = k === 'hold' ? 'Extended Hold' : k === 'overdue' ? 'Overdue · Soft hold' : k === 'grace' ? 'Grace · Locked' : k === 'paid' ? 'Active · Paid' : 'Active · Pending';
        const stTone = k === 'hold' ? 'b' : k === 'overdue' ? 'r' : k === 'grace' ? 'y' : 'g';

        // Lifecycle nodes: done = check, current = tone icon (watch for hold), future = empty dashed
        const graceFrom = st.due ? renShort(renAddDays(st.due, 1)) : '', graceTo = st.due ? renShort(renAddDays(st.due, REN_GRACE_DAYS)) : '';
        const left = k === 'hold' ? Math.max(0, Math.round((st.hold.until - today) / REN_DAY_MS)) : 0;
        const reached = k === 'hold' ? 2 : k === 'overdue' ? 2 : k === 'grace' ? 1 : 0; // index of the last reached node
        const nodes = [
            { t:'Active / Paid', d: renCycleTxt(s.dueDate), tone:'g', icon:'check' },
            { t:'Grace · Locked', d: k === 'hold' || k === 'overdue' || k === 'grace' ? `${graceFrom} – ${graceTo}` : '1–7 days late', tone:'y', icon:'check' },
            k === 'hold'
                ? { t:'Extended Hold', d:`Till ${renShort(st.hold.until)} · ${left} day${left === 1 ? '' : 's'} left`, tone:'b', icon:'watch' }
                : { t:'Overdue · Hold', d: k === 'overdue' ? `${st.late} days late` : '> 7 days late', tone:'r', icon:'priority_high' },
            { t:'Released / Vacant', d: k === 'hold' ? `After ${renShort(st.hold.until)}` : 'Seat freed', tone:'n', icon:'event_seat' }
        ];
        // which node is current
        const curIdx = k === 'hold' ? 2 : k === 'overdue' ? 2 : k === 'grace' ? 1 : 0;
        const nodeState = i => i < curIdx ? 'done' : i === curIdx ? 'cur' : 'future';
        const tlHtml = nodes.map((n, i) => {
            const stt = nodeState(i);
            const isDone = stt === 'done' || (stt === 'cur' && i <= 1);   // active/grace show a check when reached
            const ico = stt === 'future' ? '' : (stt === 'cur' && i >= 2 ? n.icon : (i === 3 ? '' : 'check'));
            const col = stt === 'future' ? '#cbd5e1' : TONE[n.tone];
            const cls = stt === 'future' ? 'empty' : '';
            const seg = i < curIdx ? TONE[nodes[i].tone] : null;
            const segCls = i < 3 ? (seg ? 'solid' : 'dash') : '';
            const segCol = seg || '#cbd5e1';
            const nameCol = stt === 'future' ? '#94a3b8' : TONE[n.tone];
            return `<div class="rd-node ${segCls}" style="--seg:${segCol}">
                <span class="rd-c ${cls}" style="--c:${col};--r:${stt === 'cur' ? TONE[n.tone] + '2e' : 'transparent'}">${ico ? `<span class="mi">${ico}</span>` : ''}</span>
                <div class="rd-nt" style="color:${nameCol}">${renEsc(n.t)}</div>
                <div class="rd-nd">${renEsc(n.d)}</div>
            </div>`;
        }).join('');

        // Extension details (hold only)
        const extra = k === 'hold' ? Math.round((st.hold.until - renDayOf(s.dueDate)) / REN_DAY_MS) : 0;
        const extHtml = k === 'hold' ? `
          <div class="rd-sec">Extension Details (Active)</div>
          <div class="rd-ext">
            <div class="rd-row"><span>Original Due</span><strong>${renEsc(fmtDate(s.dueDate))}</strong></div>
            <div class="rd-row"><span>Extended Till</span><strong>${renEsc(fmtDate(renIso(st.hold.until)))} <em>(${extra >= 0 ? '+' : ''}${extra} days)</em></strong></div>
            <div class="rd-row"><span>Reason</span><strong>${renEsc(st.hold.reason || '—')}</strong></div>
            <div class="rd-row"><span>Note</span><strong>${renEsc(st.hold.remarks || '—')}</strong></div>
          </div>` : '';

        // Smart gate access
        const g = renGateOf(cur);
        const gatePill = g === 'allowed'
            ? (k === 'hold' ? `<span class="rd-pill g">Temp Allowed · Auto-locks ${renEsc(renShort(st.hold.until))}</span>` : `<span class="rd-pill g">Gate Open</span>`)
            : g === 'locked' ? `<span class="rd-pill y">Locked · Pay to open</span>`
            : `<span class="rd-pill r">Blocked</span>`;

        el.innerHTML = `
          <div class="rd">
            <div class="rd-hd">
              <div class="rd-title">${seat ? 'Seat ' + renEsc(seat) : 'No seat assigned'}${b ? ' · ' + renEsc(b.name) : ''}</div>
              <span class="rd-pill ${stTone}">${renEsc(stLbl)}</span>
            </div>
            <div class="rd-card rd-stu">
              ${renAvatar(s, 'rd-av')}
              <div style="min-width:0;flex:1">
                <div class="rd-stu-nm">${renEsc(s.fname)} ${renEsc(s.lname)}</div>
                <div class="rd-stu-sub">${renEsc(s.id)} · Fee: ${renInr(s.netFee)}/mo</div>
                <div class="rd-stu-sub">${renEsc(s.phone || '—')}</div>
              </div>
            </div>
            <div>
              <div class="rd-sec">Seat Lifecycle Timeline</div>
              <div class="rd-tl">${tlHtml}</div>
            </div>
            ${extHtml}
            <div class="rd-gate">
              <div class="rd-sec" style="margin:0">Smart Gate Access</div>
              ${gatePill}
            </div>
            <div>
              <div class="rd-sec">Renewal preview (1 month)</div>
              <div class="rw-prev">
                <div class="row"><span>Monthly fee</span><strong>${renInr(s.netFee)}</strong></div>
                <div class="row"><span>Still unpaid</span><strong>${renInr(owed)}</strong></div>
                <div class="row"><span>Next due date</span><strong>${renEsc(nextDueTxt)}</strong></div>
              </div>
            </div>
            <button class="rw-cta" onclick="openRenewModal('${s.id}')"><span class="mi sm">payments</span> Collect ${renInr(owed || s.netFee)}${seat ? ' &amp; reactivate ' + renEsc(seat) : ''}</button>
            <div class="rw-3">
              ${k === 'hold' ? `<button class="rw-btn pri wide" onclick="renOpenManage('${s.id}')"><span class="mi sm">tune</span> Manage extended hold</button>` : (['grace','overdue'].includes(k) ? `<button class="rw-btn pri wide" onclick="renOpenHold('${s.id}')"><span class="mi sm">watch</span> Extend hold</button>` : '')}
              <button class="rw-btn" onclick="waQuick('${s.id}','fee_due')"><span class="mi sm">chat</span> Send reminder</button>
              ${seat ? `<button class="rw-btn dng" onclick="renRelease('${s.id}')"><span class="mi sm">event_busy</span> Release seat</button>` : '<span></span>'}
            </div>
          </div>`;
    }

    function openRenewModal(id) {
        const s = DB.students.find(x => x.id === id);
        if (!s) return;
        renewStudentId = id;
        const b = DB.batches.find(x => x.id === s.batchId);

        // Show previous unpaid balance if any
        const prevBal = Math.max(0, s.netFee - (s.paidAmt || 0));
        const prevBalHtml = prevBal > 0
            ? `<div style="margin-top:4px;font-size:10px;color:#c2410c;font-weight:600">⚠ ₹${prevBal} still unpaid from previous period</div>`
            : '';

        document.getElementById('mRenewStudentInfo').innerHTML =
            `<div style="display:flex;align-items:center;gap:10px">
      <div style="width:36px;height:36px;border-radius:9px;background:${s.color};display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;color:#fff">${(s.fname?.[0]||'')+(s.lname?.[0]||'')}</div>
      <div>
        <div style="font-weight:600;font-size:13px">${s.fname} ${s.lname}</div>
        <div style="font-size:11px;color:var(--tx3)">${b?b.name:'—'} · Current due: ${fmtDate(s.dueDate)}</div>
        ${prevBalHtml}
      </div>
    </div>`;

        document.getElementById('ren-fee').value    = s.netFee;
        document.getElementById('ren-extend').value = '1';
        document.getElementById('ren-balance-warn').style.display = 'none';
        // Clear manual edit flag so fee auto-updates with months on fresh open
        delete document.getElementById('ren-fee').dataset.manualEdit;
        document.getElementById('ren-fee').oninput = function() {
            this.dataset.manualEdit = '1'; // staff typed — stop auto-updating fee
            updateRenewDate();
        };
        document.getElementById('ren-extend').onchange  = updateRenewDate;
        updateRenewDate();
        openM('mRenew');
    }

    function updateRenewDate() {
        const s = DB.students.find(x => x.id === renewStudentId);
        if (!s) return;
        const months = +document.getElementById('ren-extend').value;
        const base   = new Date(s.dueDate) < new Date() ? new Date() : new Date(s.dueDate);
        base.setMonth(base.getMonth() + months);
        const dateEl = document.getElementById('ren-newdate');
        dateEl.value = base.toISOString().split('T')[0];
        dateEl.min   = new Date().toISOString().split('T')[0];
        dateEl.onchange = updateRenewDate;

        // Auto-update fee = netFee x months (skip if staff manually edited the fee)
        const feeEl   = document.getElementById('ren-fee');
        if (!feeEl.dataset.manualEdit) feeEl.value = s.netFee * months;

        const fee    = +feeEl.value || 0;
        const netFee = s.netFee * months;
        const balance = netFee - fee;
        const d       = base.toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'});
        const sumEl   = document.getElementById('ren-summary');
        const warnEl  = document.getElementById('ren-balance-warn');

        if (fee >= netFee) {
            // Full payment
            sumEl.style.cssText = 'margin-top:12px;padding:10px 12px;border-radius:var(--r2);font-size:12px;color:var(--tx2);background:rgba(22,163,74,.07);border:1px solid rgba(22,163,74,.2)';
            sumEl.innerHTML     = `✅ <strong>${months} month${months>1?'s':''}</strong> extension · Due: <strong>${d}</strong> · ₹${fee} — <strong style="color:#16a34a">Fully Paid</strong>`;
            warnEl.style.display = 'none';
        } else if (fee > 0) {
            // Partial payment
            sumEl.style.cssText = 'margin-top:12px;padding:10px 12px;border-radius:var(--r2);font-size:12px;color:var(--tx2);background:rgba(234,88,12,.06);border:1px solid rgba(234,88,12,.25)';
            sumEl.innerHTML     = `◑ <strong>${months} month${months>1?'s':''}</strong> extension · Due: <strong>${d}</strong> · ₹${fee} paid of ₹${netFee}`;
            warnEl.style.display = 'block';
            warnEl.innerHTML    = `⚠ <strong>₹${balance} balance remaining</strong> — student will be marked as <strong>Partial Paid</strong>. Collect the remaining amount later via Fee Collection.`;
        } else {
            // No amount entered yet
            sumEl.style.cssText = 'margin-top:12px;padding:10px 12px;border-radius:var(--r2);font-size:12px;color:var(--tx2);background:rgba(22,163,74,.07);border:1px solid rgba(22,163,74,.2)';
            sumEl.innerHTML     = `✅ <strong>${months} month${months>1?'s':''}</strong> extension · Due: <strong>${d}</strong>`;
            warnEl.style.display = 'none';
        }
    }

    async function confirmRenew() {
        const s = DB.students.find(x => x.id === renewStudentId);
        if (!s) return;
        const newDate = document.getElementById('ren-newdate').value;
        const fee     = +document.getElementById('ren-fee').value || 0;
        const mode    = document.getElementById('ren-mode').value;
        const notes   = document.getElementById('ren-notes').value;
        const months  = +document.getElementById('ren-extend').value;

        // ── Validate ──
        if (!newDate) return toast('⚠ Please set a new due date', 'wn');
        if (new Date(newDate) < new Date(new Date().toISOString().split('T')[0]))
            return toast('⚠ Due date cannot be in the past', 'wn');
        if (fee <= 0) return toast('⚠ Fee amount must be greater than 0', 'wn');

        // ── Save to DB ──
        try {
            const res = await apiPost('renew_student', {
                student_id: s.id,
                amount:     fee,
                months:     months,
                mode:       mode,
                note:       notes,
                new_due_date: newDate
            });
            if (!res.success) {
                toast('❌ Renewal failed: ' + (res.error || 'Unknown error'), 'er');
                return;
            }
            // ── Update local DB state ──
            s.dueDate  = newDate;
            s.paidAmt  = (s.paidAmt || 0) + fee;
            const bal  = Math.max(0, s.netFee - s.paidAmt);
            s.feeStatus = s.paidAmt >= s.netFee ? 'paid' : (s.paidAmt > 0 ? 'partial' : 'pending');
            s.paidOn   = new Date().toISOString().split('T')[0];

            // Push invoice with correct balance and status
            if (res.invoice_id) {
                DB.invoices.unshift({
                    id: res.invoice_id, studentId: s.id,
                    type: `Renewal (${months}mo)`, amount: fee,
                    baseFee: s.baseFee, discount: s.baseFee - s.netFee,
                    netFee: s.netFee, paidAmt: fee,
                    balance: bal,
                    date: new Date().toISOString().split('T')[0],
                    month: new Date().toLocaleDateString('en-IN', {month:'long', year:'numeric'}),
                    mode, status: s.feeStatus
                });
            }

            auditLog('renewal', `Renewed ${s.fname} ${s.lname} — ${months}mo, ₹${fee} (${mode})${notes?' — '+notes:''}${bal>0?' · ₹'+bal+' balance remaining':''}`);
            addActivity('🔄', 'rgba(61,111,240,.14)', `Renewed <strong>${s.fname} ${s.lname}</strong> for ${months} month${months>1?'s':''}${bal>0?' — ₹'+bal+' still due':''}`);
            closeM('mRenew');
            const toastMsg = s.feeStatus === 'partial'
                ? `◑ ${s.fname} partially renewed — ₹${bal} still due`
                : `✅ ${s.fname} renewed for ${months} month${months>1?'s':''}!`;
            toast(toastMsg, s.feeStatus === 'partial' ? 'wn' : 'ok');
            renderRenewal(); renderStudents(); updateBadges();
        } catch(e) {
            toast('❌ Network error: ' + e.message, 'er');
        }
    }

    function sendRenewalWA() {
        const s = DB.students.find(x => x.id === renewStudentId);
        if (!s) return;
        const newDate  = document.getElementById('ren-newdate').value;
        const fee      = +document.getElementById('ren-fee').value || 0;
        const months   = document.getElementById('ren-extend').value;
        const d        = new Date(newDate).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'});
        const balance  = Math.max(0, s.netFee - fee);
        const isPartial = fee > 0 && fee < s.netFee;

        const msg = isPartial
            ? `🔄 *Renewal Confirmation (Partial Payment)*

Dear *${s.fname} ${s.lname}*,

Your library membership has been renewed!

✅ *Details:*
• Extended By: ${months} month(s)
• Fee Paid: ₹${fee}
• Balance Due: ₹${balance}
• New Due Date: ${d}
• Seat: ${s.seat||'—'}

⚠ Please pay the remaining ₹${balance} at your earliest convenience.

🏫 ${DB.settings.name}
📞 ${DB.settings.phone}`
            : `🔄 *Renewal Confirmation*

Dear *${s.fname} ${s.lname}*,

Your library membership has been renewed!

✅ *Details:*
• Extended By: ${months} month(s)
• Fee Paid: ₹${fee}
• New Due Date: ${d}
• Seat: ${s.seat||'—'}

Thank you! 📚

🏫 ${DB.settings.name}
📞 ${DB.settings.phone}`;
        waSendDirect(s.phone, msg, s.fname+' '+s.lname);
    }

    async function bulkRenew() {
        const today = new Date(); today.setHours(0,0,0,0);
        const due   = DB.students.filter(s => new Date(s.dueDate) <= today);
        if (!due.length) return toast('No overdue students', 'wn');
        if (!confirm(`Renew ${due.length} overdue students by 1 month?`)) return;

        let ok = 0, fail = 0;
        for (const s of due) {
            const base = new Date(s.dueDate) < today ? new Date() : new Date(s.dueDate);
            base.setMonth(base.getMonth() + 1);
            const newDue = base.toISOString().split('T')[0];
            try {
                const res = await apiPost('renew_student', {
                    student_id: s.id, amount: s.netFee,
                    months: 1, mode: 'Cash', note: 'Bulk renewal', new_due_date: newDue
                });
                if (res.success) {
                    s.dueDate   = newDue;
                    s.paidAmt   = (s.paidAmt || 0) + s.netFee;
                    s.feeStatus = s.paidAmt >= s.netFee ? 'paid' : 'partial';
                    ok++;
                } else { fail++; }
            } catch(e) { fail++; }
        }
        auditLog('renewal', `Bulk renewal — ${ok} students extended 1 month${fail?', '+fail+' failed':''}`);
        toast(`✅ ${ok} students renewed!${fail?' ⚠ '+fail+' failed':''}`, ok ? 'ok' : 'er');
        renderRenewal(); renderStudents(); updateBadges();
    }

    // ══════════════════════════════════════════════════════════════
    // ═══ FEATURE 25: STAFF ATTENDANCE & SALARY ════════════════════
    // ══════════════════════════════════════════════════════════════
    // staffAttData: { 'YYYY-MM-DD': { 'SF-001': 'present'|'absent'|'half' } }
    if (!DB.staffAtt) DB.staffAtt = {};
    if (!DB.staffSalary) DB.staffSalary = {}; // { 'SF-001': 30000 } monthly base

    async function renderStaffAtt() {
        const dateEl = document.getElementById('staffAttDate');
        if (!dateEl.value) dateEl.value = new Date().toISOString().split('T')[0];
        const date = dateEl.value;
        DB.staffAtt[date] = {}; // always reset before loading fresh from DB

        // ── Load from DB, fall back to localStorage ──
        try {
            const res = await apiGet('get_staff_attendance', { date });
            if (res && res.attendance && Object.keys(res.attendance).length) {
                // DB has data — use it as source of truth, no fallback
                Object.entries(res.attendance).forEach(([sfId, row]) => {
                    DB.staffAtt[date][sfId] = (typeof row === 'string') ? row : (row.status || 'present');
                });
            } else {
                // DB empty — try localStorage
                const stored = JSON.parse(localStorage.getItem(STAFF_ATT_KEY) || '{}');
                if (stored[date]) Object.entries(stored[date]).forEach(([id,s]) => { DB.staffAtt[date][id] = s.status || s; });
            }
        } catch(e) {
            const stored = JSON.parse(localStorage.getItem(STAFF_ATT_KEY) || '{}');
            if (stored[date]) Object.entries(stored[date]).forEach(([id,s]) => { DB.staffAtt[date][id] = s.status || s; });
        }

        document.getElementById('staffAttList').innerHTML = DB.staff.map(sf => {
            const cur = DB.staffAtt[date][sf.id] !== undefined ? DB.staffAtt[date][sf.id] : 'present';
            const av  = (sf.name||'?').split(' ').filter(Boolean).map(p=>p[0]).join('').toUpperCase().slice(0,2)||'?';
            return `<div class="att-row">
      <div class="att-av" style="background:${sf.color||'var(--ac)'}">${av}</div>
      <div style="flex:1">
        <div class="att-name">${sf.name}</div>
        <div class="att-role">${sf.role}</div>
      </div>
      <div class="att-toggle">
        <button class="att-btn att-p ${cur==='present'?'active':''}" onclick="setStaffAtt('${sf.id}','present','${date}',this)">P</button>
        <button class="att-btn att-a ${cur==='absent'?'active':''}" onclick="setStaffAtt('${sf.id}','absent','${date}',this)">A</button>
        <button class="att-btn att-h ${cur==='half'?'active':''}" onclick="setStaffAtt('${sf.id}','half','${date}',this)">½</button>
      </div>
    </div>`;
        }).join('') || '<div class="empty"><div class="et">No staff members</div></div>';

        renderStaffSalary();
        renderStaffAttSummary();
    }

    function setStaffAtt(sfId, status, date, btn) {
        if (!DB.staffAtt[date]) DB.staffAtt[date] = {};
        DB.staffAtt[date][sfId] = status;
        const row = btn.closest('.att-toggle');
        row.querySelectorAll('.att-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
    }

    async function saveStaffAtt() {
        const date = document.getElementById('staffAttDate').value;
        if (!date) return toast('Select a date first', 'wn');
        const dayAtt = DB.staffAtt[date] || {};
        if (!Object.keys(dayAtt).length) return toast('No attendance marked', 'wn');

        const attendance = {};
        Object.entries(dayAtt).forEach(([sfId, status]) => { attendance[sfId] = { status }; });

        let savedToServer = false;
        try {
            const res = await apiPost('save_staff_attendance', { date, attendance });
            if (res && res.success) {
                savedToServer = true;
            }
            // if unknown action — silent fallback to local
        } catch(e) { /* fallback */ }

        // Always persist locally so data is never lost
        try {
            const stored = JSON.parse(localStorage.getItem(STAFF_ATT_KEY) || '{}');
            stored[date] = attendance;
            localStorage.setItem(STAFF_ATT_KEY, JSON.stringify(stored));
        } catch(e) {}

        auditLog('staff', `Staff attendance saved for ${date}`);
        toast(`Attendance saved for ${date}!`, 'ok');
        renderStaffAttSummary();
    }

    async function saveSalaries() {
        const salaries = {};
        document.querySelectorAll('.salary-input').forEach(inp => {
            const sfId = inp.dataset.staffId;
            const val  = parseInt(inp.value) || 0;
            if (sfId && val > 0) salaries[sfId] = val;
        });
        if (!Object.keys(salaries).length) return toast('Enter at least one salary amount', 'wn');
        try {
            const res = await apiPost('save_salary', { salaries });
            if (res.success) {
                Object.entries(salaries).forEach(([id, amt]) => DB.staffSalary[id] = amt);
                renderStaffSalary();
                toast('✅ Salaries saved!', 'ok');
            } else toast('❌ ' + (res.error || 'Failed to save'), 'er');
        } catch(e) { toast('❌ Error: ' + e.message, 'er'); }
    }

    function renderStaffSalary() {
        const selEl = document.getElementById('staffSalMonth');
        // Populate months if empty
        if (!selEl.options.length) {
            for (let i = 0; i < 6; i++) {
                const d = new Date(); d.setMonth(d.getMonth() - i);
                const val = d.toISOString().slice(0,7);
                const lbl = d.toLocaleDateString('en-IN',{month:'long',year:'numeric'});
                const opt = new Option(lbl, val);
                selEl.appendChild(opt);
            }
        }
        const month = selEl.value || new Date().toISOString().slice(0,7);
        let total = 0;

        document.getElementById('staffSalList').innerHTML = DB.staff.map(sf => {
            const base    = DB.staffSalary[sf.id] || 0;
            // Count working days this month
            const daysInMonth = new Date(month.split('-')[0], month.split('-')[1], 0).getDate();
            let present=0, absent=0, half=0;
            for (let d=1; d<=daysInMonth; d++) {
                const key  = `${month}-${String(d).padStart(2,'0')}`;
                const stat = (DB.staffAtt[key]||{})[sf.id] || 'present';
                if (stat==='present') present++;
                else if (stat==='absent') absent++;
                else half += 0.5;
            }
            const worked  = present + half;
            const salary  = base > 0 ? Math.round((base / daysInMonth) * worked) : 0;
            total += salary;
            return `<div class="sal-row">
      <div>
        <div style="font-size:12.5px;font-weight:600">${sf.name}</div>
        <div class="sal-days">P:${present} A:${absent} ½:${half*2} · ${worked.toFixed(1)}/${daysInMonth} days</div>
        ${base===0?'<div style="font-size:10px;color:var(--ro)">Set salary below</div>':''}
      </div>
      <div style="text-align:right">
        <div class="sal-amt">${salary>0?'₹'+salary.toLocaleString():'—'}</div>
        <input type="number" value="${base||''}" placeholder="Base₹"
          class="salary-input" data-staff-id="${sf.id}"
          style="width:80px;font-size:11px;padding:3px 6px;margin-top:4px;text-align:right"
          onchange="DB.staffSalary['${sf.id}']=+this.value;renderStaffSalary()" title="Monthly base salary">
      </div>
    </div>`;
        }).join('') || '<div style="color:var(--tx3);font-size:12px;padding:10px">No staff added yet</div>';

        document.getElementById('staffSalTotal').textContent = total > 0 ? '₹' + total.toLocaleString() : '₹0';
        const saveBtn = document.getElementById('saveSalBtn');
        if (saveBtn) saveBtn.onclick = saveSalaries;
    }

    async function renderStaffAttSummary() {
        const month = new Date().toISOString().slice(0,7);
        // ── Load monthly summary from DB ──
        let dbSummary = {};
        try {
            const rows = await apiGet('get_staff_attendance_summary', { month });
            if (rows && Array.isArray(rows)) rows.forEach(r => { dbSummary[r.id] = r; });
            // if unknown action or empty — fall through to localStorage below
        } catch(e) { /* fallback */ }
        // Supplement with localStorage data if DB had nothing
        if (!Object.keys(dbSummary).length) {
            const stored = JSON.parse(localStorage.getItem(STAFF_ATT_KEY) || '{}');
            const daysInMonth2 = new Date(month.split('-')[0], month.split('-')[1], 0).getDate();
            DB.staff.forEach(sf => {
                let p=0,a=0,h=0;
                for (let d=1;d<=daysInMonth2;d++) {
                    const key=`${month}-${String(d).padStart(2,'0')}`;
                    const dayData = stored[key] || {};
                    const s = (dayData[sf.id] && (dayData[sf.id].status || dayData[sf.id])) || (DB.staffAtt[key]||{})[sf.id] || 'present';
                    if(s==='present')p++; else if(s==='absent')a++; else h++;
                }
                dbSummary[sf.id] = { id: sf.id, present: p, absent: a, half: h };
            });
        }

        const daysInMonth = new Date(month.split('-')[0], month.split('-')[1], 0).getDate();

        document.getElementById('staffAttSummary').innerHTML = DB.staff.map(sf => {
            let p, a, h;
            if (dbSummary[sf.id]) {
                p = +dbSummary[sf.id].present;
                a = +dbSummary[sf.id].absent;
                h = +dbSummary[sf.id].half;
            } else {
                p = 0; a = 0; h = 0;
                for (let d = 1; d <= daysInMonth; d++) {
                    const key = `${month}-${String(d).padStart(2,'0')}`;
                    const s   = (DB.staffAtt[key]||{})[sf.id] || 'present';
                    if (s==='present') p++; else if (s==='absent') a++; else h++;
                }
            }
            const pct = Math.round(((p + h*0.5) / daysInMonth) * 100);
            return `<div class="sa-card">
      <div style="font-size:12px;font-weight:600;margin-bottom:6px">${sf.name}</div>
      <div style="font-size:22px;font-weight:700;font-family:var(--fm);color:${pct>=90?'var(--em)':pct>=70?'var(--gd)':'var(--ro)'}">${pct}%</div>
      <div style="font-size:10px;color:var(--tx3);margin-top:4px">P:${p} A:${a} ½:${h}</div>
      <div style="margin-top:8px;height:4px;background:var(--sf2);border-radius:2px;overflow:hidden">
        <div style="height:100%;border-radius:2px;background:${pct>=90?'var(--em)':pct>=70?'var(--gd)':'var(--ro)'};width:${pct}%;transition:width .6s"></div>
      </div>
      <button class="btn bg" style="font-size:10px;padding:3px 8px;margin-top:8px" onclick="openSalarySlip('${sf.id}')">📄 Slip</button>
    </div>`;
        }).join('');
    }

    function openSalarySlip(sfId) {
        const sf    = DB.staff.find(x => x.id === sfId);
        if (!sf) return;
        const month = document.getElementById('staffSalMonth').value || new Date().toISOString().slice(0,7);
        const base  = DB.staffSalary[sfId] || 0;
        const daysInMonth = new Date(month.split('-')[0], month.split('-')[1], 0).getDate();
        let p=0, a=0, h=0;
        for (let d=1; d<=daysInMonth; d++) {
            const key = `${month}-${String(d).padStart(2,'0')}`;
            const s   = (DB.staffAtt[key]||{})[sfId] || 'present';
            if (s==='present') p++; else if (s==='absent') a++; else h++;
        }
        const worked  = p + h*0.5;
        const salary  = base > 0 ? Math.round((base / daysInMonth) * worked) : 0;
        const mLabel  = new Date(month).toLocaleDateString('en-IN',{month:'long',year:'numeric'});
        document.getElementById('mSalarySlipContent').innerHTML = `
    <div style="padding:4px 0">
      <div style="text-align:center;margin-bottom:16px;padding-bottom:14px;border-bottom:2px solid var(--ac)">
        <div style="font-size:16px;font-weight:700;color:var(--ac)">${DB.settings.name}</div>
        <div style="font-size:12px;color:var(--tx3)">${DB.settings.addr}</div>
        <div style="font-size:13px;font-weight:600;margin-top:8px">SALARY SLIP — ${mLabel.toUpperCase()}</div>
      </div>
      <div style="display:flex;justify-content:space-between;margin-bottom:14px">
        <div><div style="font-size:13px;font-weight:700">${sf.name}</div><div style="font-size:11px;color:var(--tx3)">${sf.role} · ${sf.id}</div></div>
      </div>
      <div style="background:var(--sf2);border-radius:var(--r2);padding:12px;margin-bottom:12px">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:12px">
          <div><span style="color:var(--tx3)">Working Days</span><div style="font-weight:600">${daysInMonth}</div></div>
          <div><span style="color:var(--tx3)">Days Present</span><div style="font-weight:600;color:var(--em)">${p}</div></div>
          <div><span style="color:var(--tx3)">Days Absent</span><div style="font-weight:600;color:var(--ro)">${a}</div></div>
          <div><span style="color:var(--tx3)">Half Days</span><div style="font-weight:600;color:var(--gd)">${h}</div></div>
        </div>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 12px;background:rgba(61,111,240,.07);border-radius:var(--r2)">
        <span style="font-size:13px;font-weight:600">Net Salary</span>
        <span style="font-size:20px;font-weight:700;font-family:var(--fm);color:var(--ac)">₹${salary.toLocaleString()}</span>
      </div>
      <div style="margin-top:10px;font-size:10px;color:var(--tx3);text-align:center">Base: ₹${base.toLocaleString()}/month · Worked: ${worked}/${daysInMonth} days</div>
    </div>`;
        openM('mSalarySlip');
    }

    function printSalarySlip() {
        const w = window.open('', '_blank');
        w.document.write('<html><head><title>Salary Slip</title><style>body{font-family:sans-serif;padding:30px;color:#1e293b;max-width:500px;margin:auto}@media print{body{padding:0}}</style></head><body>');
        w.document.write(document.getElementById('mSalarySlipContent').innerHTML);
        w.document.write('</body></html>');
        w.document.close();
        w.print();
    }

    // ══════════════════════════════════════════════════════════════
    // ═══ FEATURE 30: AUDIT LOG ════════════════════════════════════
    // ══════════════════════════════════════════════════════════════
    if (!DB.auditLog) DB.auditLog = [];

    function auditLog(type, text) {
        const who = '<?= $staffName ?>';
        DB.auditLog.unshift({
            id: Date.now(),
            who,
            type,
            text,
            time: new Date().toLocaleString('en-IN', {day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'}),
            ts: Date.now()
        });
        if (DB.auditLog.length > 500) DB.auditLog = DB.auditLog.slice(0, 500);

        // Save to database
        apiPost('save_audit_log', { type, text, who }).catch(() => {});
    }

    // Patch existing functions to log — wrap addActivity
    const _origAddActivity = addActivity;
    window.addActivity = function(icon, bg, text) {
        _origAddActivity(icon, bg, text);
        // Refresh live activity panel if dashboard is visible
        const actEl = document.getElementById('dashLiveAct');
        if (actEl && document.getElementById('page-dashboard').classList.contains('active')) {
            actEl.innerHTML = DB.activities.slice(0,12).map((a,i) =>
                `<div class="act-it" style="padding:8px 16px;animation:fuUp .25s ease both">
        <div class="act-d" style="background:${a.bg||'rgba(61,111,240,.1)'}">${a.icon||'📌'}</div>
        <div style="flex:1;min-width:0"><div class="act-tx" style="font-size:11.5px">${a.text}</div>
        <div class="act-tm">${a.time||'Just now'}</div></div>
      </div>`).join('');
            const timeEl = document.getElementById('liveActTime');
            if (timeEl && DB.activities.length) timeEl.textContent = DB.activities[0].time || 'Just now';
        }
        const type = icon==='💬'?'whatsapp':icon==='💰'||icon==='🧾'?'fee':icon==='📚'||icon==='🔄'?'book':icon==='🆕'||icon==='✏'?'student':icon==='⚙'?'settings':'other';
        const cleanText = text.replace(/<[^>]+>/g,'');
        DB.auditLog.unshift({ id:Date.now(), who:'<?= $staffName ?>', type, text:cleanText, time:new Date().toLocaleString('en-IN',{day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'}), ts:Date.now() });
        if (DB.auditLog.length>500) DB.auditLog=DB.auditLog.slice(0,500);
        apiPost('save_audit_log', { type, text: cleanText, who: '<?= $staffName ?>' }).catch(() => {});
    };

    // ═══ AUDIT LOG — REDESIGN ═══════════════════════════════════
    const _AUDIT_TYPE_CFG = {
        fee:      { label:'Fee',       icon:'₹', ac:'#1a8c4e', bg:'#e8f7ef', border:'#a3d9b8' },
        student:  { label:'Student',   icon:'◉', ac:'#2d5be3', bg:'#eef2fd', border:'#a8baff' },
        book:     { label:'Book',      icon:'▣', ac:'#6435c9', bg:'#f0eaff', border:'#c9b0ff' },
        staff:    { label:'Staff',     icon:'⬡', ac:'#b5620f', bg:'#fdf2e3', border:'#f5c97a' },
        renewal:  { label:'Renewal',   icon:'↺', ac:'#0e7ab5', bg:'#e6f4fc', border:'#88c9ef' },
        whatsapp: { label:'WhatsApp',  icon:'◆', ac:'#1a8c4e', bg:'#e8f7ef', border:'#a3d9b8' },
        settings: { label:'Settings',  icon:'◈', ac:'#8a847a', bg:'#f0ede8', border:'#c9c3b8' },
        other:    { label:'Other',     icon:'●', ac:'#8a847a', bg:'#f0ede8', border:'#c9c3b8' },
    };
    let _auditPage = 1;
    const _AUDIT_PER = 10;

    function _auditGetFiltered() {
        const type = document.getElementById('auditFilter')?.value || 'all';
        const who  = document.getElementById('auditWhoFilter')?.value || 'all';
        const q    = (document.getElementById('auditSearch')?.value || '').toLowerCase();
        return (DB.auditLog || []).filter(a => {
            if (type !== 'all' && a.type !== type) return false;
            if (who  !== 'all' && a.who  !== who)  return false;
            if (q && !a.text?.toLowerCase().includes(q) && !a.who?.toLowerCase().includes(q) && !a.type?.toLowerCase().includes(q)) return false;
            return true;
        });
    }

    function _auditPopulateWho() {
        const sel = document.getElementById('auditWhoFilter');
        if (!sel) return;
        const cur = sel.value;
        const whoSet = [...new Set((DB.auditLog || []).map(a => a.who).filter(Boolean))];
        sel.innerHTML = '<option value="all">All staff</option>' + whoSet.map(w => `<option value="${w}">${w}</option>`).join('');
        if (whoSet.includes(cur)) sel.value = cur;
    }

    function renderAudit() {
        _auditPopulateWho();

        // ── Stat chips ──
        const statsEl = document.getElementById('auditStats');
        const total   = (DB.auditLog || []).length;
        const curType = document.getElementById('auditFilter')?.value || 'all';
        const allOn   = curType === 'all';
        let chips = `<span class="audit-stat-chip ${allOn?'asc-on':''}" style="--asc-cl:var(--tx);--asc-bg:var(--sf2)" onclick="document.getElementById('auditFilter').value='all';_auditPage=1;renderAudit()">
            All <span class="asc-count">${total}</span>
        </span>`;
        Object.entries(_AUDIT_TYPE_CFG).forEach(([t, c]) => {
            const cnt = (DB.auditLog || []).filter(a => a.type === t).length;
            if (!cnt) return;
            const on = curType === t;
            chips += `<span class="audit-stat-chip ${on?'asc-on':''}" style="--asc-cl:${c.ac};--asc-bg:${c.bg}" onclick="document.getElementById('auditFilter').value='${t}';_auditPage=1;renderAudit()">
                <span class="asc-icon">${c.icon}</span>
                <span class="asc-label">${c.label}</span>
                <span class="asc-count">${cnt}</span>
            </span>`;
        });
        if (statsEl) statsEl.innerHTML = chips;

        // ── Filter + paginate ──
        const filtered   = _auditGetFiltered();
        const totalF     = filtered.length;
        const totalPages = Math.ceil(totalF / _AUDIT_PER);
        if (_auditPage > totalPages) _auditPage = 1;
        const start = (_auditPage - 1) * _AUDIT_PER;
        const slice = filtered.slice(start, start + _AUDIT_PER);

        const countEl = document.getElementById('auditCount');
        if (countEl) countEl.textContent = totalF + (totalF === 1 ? ' entry' : ' entries');

        const listEl = document.getElementById('auditList');
        if (!listEl) return;

        if (!totalF) {
            listEl.innerHTML = `<div class="audit-empty">
                <div class="audit-empty-ico">◎</div>
                <div class="audit-empty-t">No entries found</div>
                <div class="audit-empty-s">Try adjusting your filters or search query</div>
            </div>`;
            const pg = document.getElementById('auditPg');
            if (pg) pg.style.display = 'none';
            return;
        }

        let html = '';
        let lastDate = null;
        slice.forEach(a => {
            const dateLabel = (a.time || '').split(',')[0] || 'Unknown';
            if (dateLabel !== lastDate) {
                html += `<div class="audit-date-sep">${dateLabel}</div>`;
                lastDate = dateLabel;
            }
            const c    = _AUDIT_TYPE_CFG[a.type] || _AUDIT_TYPE_CFG.other;
            const time = (a.time || '').split(',').slice(1).join(',').trim() || a.time || '';
            html += `<div class="audit-log-entry" style="--ale-cl:${c.ac}">
                <div class="ale-accent"></div>
                <div class="ale-body">
                    <div class="ale-top">
                        <span class="ale-who">${a.who || 'System'}</span>
                        <span class="ale-who-sep">·</span>
                        <span class="ale-tag" style="background:${c.bg};color:${c.ac};border-color:${c.border}">${c.label}</span>
                    </div>
                    <div class="ale-text">${a.text || ''}</div>
                </div>
                <div class="ale-right">
                    <span class="ale-ts">${time}</span>
                    <button class="ale-del" title="Remove entry" onclick="auditDeleteEntry(${a.id})">
                        <svg width="11" height="11" viewBox="0 0 11 11" fill="none"><path d="M1.5 2.5h8M4 2.5V1.5h3v1M3.5 2.5L4 9.5h3l.5-7" stroke="currentColor" stroke-width="1.1" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
            </div>`;
        });
        listEl.innerHTML = html;

        // ── Pagination ──
        const pgRow  = document.getElementById('auditPg');
        const pgInfo = document.getElementById('auditPgInfo');
        const pgBtns = document.getElementById('auditPgBtns');
        if (totalPages > 1) {
            if (pgRow)  pgRow.style.display = 'flex';
            if (pgInfo) pgInfo.textContent = `${start + 1}–${Math.min(start + _AUDIT_PER, totalF)} of ${totalF}`;
            if (pgBtns) {
                let b = `<button class="audit-pg-btn" onclick="_auditGoPage(${_auditPage - 1})" ${_auditPage === 1 ? 'disabled' : ''}>‹</button>`;
                for (let p = 1; p <= totalPages; p++) {
                    b += `<button class="audit-pg-btn ${p === _auditPage ? 'apg-on' : ''}" onclick="_auditGoPage(${p})">${p}</button>`;
                }
                b += `<button class="audit-pg-btn" onclick="_auditGoPage(${_auditPage + 1})" ${_auditPage === totalPages ? 'disabled' : ''}>›</button>`;
                pgBtns.innerHTML = b;
            }
        } else {
            if (pgRow) pgRow.style.display = 'none';
        }
    }

    function _auditGoPage(p) {
        _auditPage = p;
        renderAudit();
        document.getElementById('page-audit')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function auditDeleteEntry(id) {
        DB.auditLog = (DB.auditLog || []).filter(a => a.id !== id);
        renderAudit();
        toast('Entry removed', 'wn');
    }

    function auditExportCSV() {
        const filtered = _auditGetFiltered();
        const rows = [['ID', 'Who', 'Type', 'Action', 'Time']];
        filtered.forEach(a => rows.push([a.id, a.who, a.type, '"' + (a.text || '').replace(/"/g, '""') + '"', a.time]));
        const csv = rows.map(r => r.join(',')).join('\n');
        const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
        const lnk = document.createElement('a');
        lnk.href = url; lnk.download = 'audit-log.csv'; lnk.click();
        URL.revokeObjectURL(url);
        toast('CSV exported', 'ok');
    }

    function clearAudit() {
        if (!confirm('Clear all audit log entries? This cannot be undone.')) return;
        DB.auditLog = [];
        renderAudit();
        toast('Audit log cleared', 'wn');
    }

    // ══════════════════════════════════════════════════════════════
    // ═══ FEATURE 14: PWA (Student App) ═══════════════════════════
    // ══════════════════════════════════════════════════════════════
    let pwaInstallPrompt = null;

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        pwaInstallPrompt = e;
        document.getElementById('pwaBanner').classList.add('show');
    });

    function installPWA() {
        if (pwaInstallPrompt) {
            pwaInstallPrompt.prompt();
            pwaInstallPrompt.userChoice.then(r => {
                if (r.outcome === 'accepted') {
                    toast('✅ App installed!', 'ok');
                    auditLog('settings', 'ERP installed as PWA app');
                }
                document.getElementById('pwaBanner').classList.remove('show');
                pwaInstallPrompt = null;
            });
        }
    }

    window.addEventListener('appinstalled', () => {
        toast('📱 App installed successfully!', 'ok');
        document.getElementById('pwaBanner').classList.remove('show');
    });

    // Register service worker for PWA
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(() => {});
        });
    }

    // ══════════════════════════════════════════════════════════════
    // ═══ PROFILE PHOTO (DP) ═══════════════════════════════════════
    // ══════════════════════════════════════════════════════════════

    function applyDP(dp) {
        if (!dp) return;
        // Update sidebar avatar
        const av = document.getElementById('sidebarAv');
        if (av) {
            av.style.cssText += ';background-image:url(' + dp + ');background-size:cover;background-position:center;';
            av.textContent = '';
        }
        // Update topbar avatar
        const tbAv = document.getElementById('tbAvImg');
        if (tbAv) {
            tbAv.style.cssText += ';background-image:url(' + dp + ');background-size:cover;background-position:center;';
            tbAv.textContent = '';
        }
        // Update settings preview
        const prev = document.getElementById('dp-preview');
        const ph   = document.getElementById('dp-placeholder');
        if (prev) { prev.src = dp; prev.style.display = 'block'; }
        if (ph)   { ph.style.display = 'none'; }
    }

    async function uploadDP() {
        const input  = document.getElementById('dp-file-input');
        const file   = input && input.files && input.files[0];
        if (!file) return;
        const status = document.getElementById('dp-status');
        if (status) status.textContent = '⏳ Uploading…';
        const fd = new FormData();
        fd.append('dp', file);
        try {
            const r   = await fetch(API + '?action=upload_dp', { method: 'POST', body: fd });
            const res = await r.json();
            if (res && res.error) {
                if (status) status.textContent = '';
                return toast('❌ ' + res.error, 'er');
            }
            applyDP(res.dp);
            if (status) { status.textContent = '✅ Saved!'; setTimeout(() => { status.textContent = ''; }, 3000); }
            toast('✅ Profile photo saved!', 'ok');
        } catch(e) {
            if (status) status.textContent = '';
            toast('❌ Upload error: ' + e.message, 'er');
        }
    }

    async function loadMyDP() {
        try {
            const res = await apiGet('get_my_dp');
            if (res && res.dp) applyDP(res.dp);
        } catch(e) { /* column may not exist yet — safe to ignore */ }
    }

    // ══════════════════════════════════════════════════════════════
    // ═══ LIBRARY LOGO ════════════════════════════════════════════
    // ══════════════════════════════════════════════════════════════

    function applyLogo(url) {
        if (!url) return;
        DB.settings.logoUrl = url;
        // Sidebar
        const icon = document.getElementById('sidebar-logo-icon');
        const img  = document.getElementById('sidebar-logo-img');
        const wrap = document.getElementById('sidebar-logo-wrap');
        if (icon) icon.style.display = 'none';
        if (img)  { img.src = url; img.style.display = 'block'; }
        if (wrap) { wrap.style.background = '#fff'; wrap.style.padding = '2px'; }
        // Settings preview
        const prev = document.getElementById('logo-preview');
        const ph   = document.getElementById('logo-placeholder');
        const rmBtn = document.getElementById('logo-remove-btn');
        if (prev)  { prev.src = url; prev.style.display = 'block'; }
        if (ph)    ph.style.display = 'none';
        if (rmBtn) rmBtn.style.display = 'inline-flex';
    }

    function clearLogoUI() {
        DB.settings.logoUrl = '';
        const icon = document.getElementById('sidebar-logo-icon');
        const img  = document.getElementById('sidebar-logo-img');
        const wrap = document.getElementById('sidebar-logo-wrap');
        if (icon) icon.style.display = '';
        if (img)  { img.src = ''; img.style.display = 'none'; }
        if (wrap) { wrap.style.background = ''; wrap.style.padding = ''; }
        const prev  = document.getElementById('logo-preview');
        const ph    = document.getElementById('logo-placeholder');
        const rmBtn = document.getElementById('logo-remove-btn');
        if (prev)  { prev.src = ''; prev.style.display = 'none'; }
        if (ph)    ph.style.display = '';
        if (rmBtn) rmBtn.style.display = 'none';
    }

    async function uploadLogo() {
        const input  = document.getElementById('logo-file-input');
        const file   = input && input.files && input.files[0];
        if (!file) return;
        const status = document.getElementById('logo-status');
        if (status) status.textContent = '⏳ Uploading…';
        const fd = new FormData();
        fd.append('logo', file);
        try {
            const r   = await fetch(API + '?action=upload_logo', { method: 'POST', body: fd });
            const res = await r.json();
            if (res && res.error) {
                if (status) status.textContent = '';
                return toast('❌ ' + res.error, 'er');
            }
            applyLogo(res.logo_url);
            if (status) { status.textContent = '✅ Saved!'; setTimeout(() => { status.textContent = ''; }, 3000); }
            toast('✅ Logo saved!', 'ok');
        } catch(e) {
            if (status) status.textContent = '';
            toast('❌ Upload error: ' + e.message, 'er');
        }
    }

    async function removeLogo() {
        if (!confirm('Remove library logo?')) return;
        try {
            await apiPost('remove_logo', {});
            clearLogoUI();
            toast('Logo removed', 'wn');
        } catch(e) {
            toast('❌ ' + e.message, 'er');
        }
    }

    async function loadLogo() {
        try {
            const res = await apiGet('get_logo');
            if (res && res.logo_url) applyLogo(res.logo_url);
        } catch(e) { /* safe to ignore */ }
    }

    // ══════════════════════════════════════════════════════════════
    // ═══ QR ATTENDANCE SYSTEM ════════════════════════════════════
    // ══════════════════════════════════════════════════════════════

    let currentQRStudentId = null;
    let adminQRObj = null;

    async function showStudentQR(studentId) {
        currentQRStudentId = studentId;
        const s = DB.students.find(x => x.id === studentId);
        if (!s) return toast('Student not found', 'er');

        // Show student info in modal
        document.getElementById('qrModalStudentInfo').innerHTML = `
    <div style="display:flex;align-items:center;gap:12px;justify-content:center;margin-bottom:4px">
      <div style="width:40px;height:40px;border-radius:50%;background:${s.color};display:flex;align-items:center;justify-content:center;font-weight:700;color:#fff;font-size:14px">${s.fname[0]}${(s.lname||'')[0]||''}</div>
      <div style="text-align:left">
        <div style="font-weight:700;font-size:14px">${s.fname} ${s.lname||''}</div>
        <div style="font-size:11px;color:var(--tx3);font-family:var(--fm)">${s.id}</div>
      </div>
    </div>`;

        openM('mStudentQR');
        await generateAdminQR(studentId);
    }

    async function generateAdminQR(studentId) {
        document.getElementById('adminQRCode').innerHTML = '<div style="width:200px;height:200px;display:flex;align-items:center;justify-content:center;color:#999;font-size:12px">Generating…</div>';
        document.getElementById('qrModalExpiry').textContent = '';
        try {
            const res = await apiPost('generate_qr_token', { student_id: studentId });
            if (res.error) return toast(res.error, 'er');
            const scanUrl = `${location.origin}/scan.php?token=${res.token}`;
            // Render QR
            document.getElementById('adminQRCode').innerHTML = '';
            if (adminQRObj) { try { adminQRObj.clear(); } catch(e){} }
            adminQRObj = new QRCode(document.getElementById('adminQRCode'), {
                text: scanUrl,
                width: 200, height: 200,
                colorDark: '#1e1b4b', colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
            const exp = new Date(res.expires_at);
            document.getElementById('qrModalExpiry').textContent = 'Valid until: ' + exp.toLocaleString('en-IN', { hour:'2-digit', minute:'2-digit', day:'numeric', month:'short' });
        } catch(e) {
            toast('QR generation failed: ' + e.message, 'er');
        }
    }

    async function regenerateQR() {
        if (!currentQRStudentId) return;
        await generateAdminQR(currentQRStudentId);
        toast('QR refreshed!', 'ok');
    }

    // ── LOAD TODAY'S QR SCANS (shown in Attendance page) ──
    async function loadQRScans() {
        const today = new Date().toISOString().split('T')[0];
        try {
            const res = await apiGet('get_todays_qr_attendance', { date: today });
            const records = res.records || [];
            document.getElementById('qrScanCount').textContent = records.length + ' scan' + (records.length !== 1 ? 's' : '');
            const el = document.getElementById('qrScanList');
            if (!records.length) {
                el.innerHTML = '<div style="text-align:center;padding:20px;color:var(--tx3);font-size:12px">No QR check-ins yet today</div>';
                return;
            }
            el.innerHTML = `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px">` +
                records.map(r => {
                    const cin  = r.check_in  ? fmtTime(r.check_in)  : '—';
                    const cout = r.check_out ? fmtTime(r.check_out) : '—';
                    const lateBadge = +r.is_late ? `<span style="background:rgba(217,119,6,.12);color:var(--gd);font-size:9px;font-weight:700;padding:2px 6px;border-radius:5px;margin-left:5px">⚠ Late ${r.late_minutes}m</span>` : '';
                    return `<div style="background:var(--sf2);border:1px solid var(--br);border-radius:10px;padding:11px 13px;display:flex;align-items:center;gap:10px">
          <div style="width:34px;height:34px;border-radius:50%;background:${r.color||'var(--ac)'};display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;flex-shrink:0">${(r.fname||'?')[0]}${(r.lname||'')[0]||''}</div>
          <div style="min-width:0">
            <div style="font-weight:600;font-size:12px;display:flex;align-items:center">${r.fname} ${r.lname||''}${lateBadge}</div>
            <div style="font-size:10px;color:var(--tx3)">${r.batch_name||''}</div>
            <div style="font-size:10px;color:var(--tx2);margin-top:2px">
              <span style="color:var(--em)">▶ ${cin}</span>
              ${r.check_out ? `<span style="color:var(--sk);margin-left:6px">■ ${cout}</span>` : '<span style="color:var(--tx3);margin-left:6px">Still inside</span>'}
            </div>
          </div>
        </div>`;
                }).join('') + '</div>';
        } catch(e) {
            // silent fail if table doesn't exist yet
        }
    }

    function fmtTime(t) {
        if (!t) return '—';
        const [h, m] = t.split(':');
        const hr = +h;
        return (hr > 12 ? hr - 12 : (hr || 12)) + ':' + m + ' ' + (hr >= 12 ? 'PM' : 'AM');
    }

    // ══════════════════════════════════════════════════════════════
    // ═══ UPI PAYMENT LINK ════════════════════════════════════════
    // ══════════════════════════════════════════════════════════════
    let _upiLink = '', _upiStu = null;

    async function sendUpiLink(stuId) {
        const s = DB.students.find(x => x.id === stuId);
        if (!s) return toast('Student not found', 'er');
        const bal = s.netFee - s.paidAmt;
        if (bal <= 0) return toast('No balance due', 'wn');

        // Populate modal
        const av = document.getElementById('upiStuAv');
        av.textContent = (s.fname[0] + (s.lname[0] || '')).toUpperCase();
        av.style.background = s.color || 'var(--ac)';
        document.getElementById('upiStuName').textContent = s.fname + ' ' + (s.lname || '');
        const b = DB.batches.find(x => x.id === s.batchId);
        document.getElementById('upiStuMeta').textContent = '#' + s.id + (b ? ' · ' + b.name : '');
        document.getElementById('upiAmtShow').textContent = '₹' + bal.toLocaleString('en-IN');
        document.getElementById('upiIdShow').textContent = DB.settings.upiId || '7282071620@okaxis';
        document.getElementById('upiLoading').style.display = 'block';
        document.getElementById('upiResult').style.display = 'none';
        _upiStu = s;
        openM('mUpiLink');

        try {
            const res = await apiPost('generate_upi_link', { student_id: stuId, amount: bal, note: 'Monthly Fee' });
            if (res.error) { toast('❌ ' + res.error, 'er'); closeM('mUpiLink'); return; }
            _upiLink = res.url;
            document.getElementById('upiLinkVal').value = res.url;
            document.getElementById('upiLoading').style.display = 'none';
            document.getElementById('upiResult').style.display = 'block';
            auditLog('fee', 'UPI link sent — ' + s.fname + ' ' + (s.lname||'') + ' ₹' + bal);
        } catch(e) {
            toast('❌ ' + e.message, 'er');
            closeM('mUpiLink');
        }
    }

    function copyUpiLink() {
        if (!_upiLink) return;
        navigator.clipboard?.writeText(_upiLink)
            .then(() => toast('✅ Link copied!', 'ok'))
            .catch(() => { document.getElementById('upiLinkVal').select(); document.execCommand('copy'); toast('Copied!', 'ok'); });
    }

    function upiSendWA() {
        if (!_upiLink || !_upiStu) return;
        const s = _upiStu;
        const bal = s.netFee - s.paidAmt;
        const msg = `💳 *Fee Payment Request*\n\nDear *${s.fname} ${s.lname||''}*,\n\nYour monthly fee of *₹${bal.toLocaleString('en-IN')}* is due.\n\n🔗 *Pay securely here:*\n${_upiLink}\n\nTap the link — pay via GPay, PhonePe, Paytm or scan the QR code.\n\n💳 UPI: ${DB.settings.upiId || '7282071620@okaxis'}\n📞 ${DB.settings.phone}\n🏫 ${DB.settings.name}`;
        openWALink(s.phone, msg);
        toast('WhatsApp opened!', 'wa');
        closeM('mUpiLink');
        addActivity('📱', 'rgba(79,142,247,.14)', `UPI link sent to <strong>${s.fname}</strong> via WhatsApp`);
    }


    // ═══════════════════════════════════════════════════════════════
    // ═══ BIOMETRIC DEVICE MANAGEMENT ════════════════════════════════
    // ═══════════════════════════════════════════════════════════════
    async function renderBiometric() {
        const admsUrl = window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '/iclock.php');
        ['admsUrl','settAdmsUrl'].forEach(id => { const el=document.getElementById(id); if(el) el.value=admsUrl; });
        const hikEl = document.getElementById('hikUrl'); if (hikEl) hikEl.value = window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '/hikvision?key=YOUR_KEY');
        await loadBiometric();
        await loadSettingsBio();
    }

    async function loadBiometric() {
        try {
            const res = await apiGet('get_biometric_devices');
            const devices = res.devices || [];
            const today = new Date().toISOString().split('T')[0];
            const pr = await apiGet('get_biometric_punches', { date: today });
            const punches = pr.punches || [];

            // Device cards
            const dc = document.getElementById('bioDeviceCards');
            if (dc) {
                dc.innerHTML = devices.length ? devices.map(d => {
                    const on = d.status === 'online';
                    const ls = d.last_seen ? timeSince(d.last_seen.replace(' ','T')) : 'Never';
                    return `<div class="panel" style="padding:0;overflow:hidden">
                        <div style="padding:14px 16px;background:${on?'#f0fdf4':'#fef2f2'};border-bottom:1px solid ${on?'#a3e8d4':'#fca5a5'};display:flex;align-items:center;justify-content:space-between">
                            <div style="display:flex;align-items:center;gap:10px">
                                <div style="width:36px;height:36px;background:${on?'#dcfce7':'#fee2e2'};border:1.5px solid ${on?'#a3e8d4':'#fca5a5'};border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px">🖐️</div>
                                <div><div style="font-size:14px;font-weight:800;color:var(--tx)">${d.device_name||d.serial_number}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">SN: ${d.serial_number}</div></div>
                            </div>
                            <span style="font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px;background:${on?'#dcfce7':'#fee2e2'};border:1.5px solid ${on?'#a3e8d4':'#fca5a5'};color:${on?'#166634':'#991b1b'}">${on?'🟢 Online':'🔴 Offline'}</span>
                        </div>
                        <div style="padding:12px 16px;display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">
                            <div style="text-align:center"><div style="font-size:10px;color:var(--tx3);font-weight:600">IP Address</div><div style="font-size:12px;font-weight:700;font-family:var(--fm)">${d.ip_address||'—'}</div></div>
                            <div style="text-align:center"><div style="font-size:10px;color:var(--tx3);font-weight:600">Last Seen</div><div style="font-size:12px;font-weight:700">${ls}</div></div>
                            <div style="text-align:center"><div style="font-size:10px;color:var(--tx3);font-weight:600">Total Punches</div><div style="font-size:12px;font-weight:700;color:var(--ac)">${d.total_punches||0}</div></div>
                        </div>
                    </div>`;
                }).join('') : '<div style="text-align:center;padding:28px;color:var(--tx3);font-size:13px;grid-column:1/-1">⚙️ No devices connected yet.<br><br>Configure your eSSL X990 or RS9N with the ADMS URL shown above.</div>';
            }

            // Punch log
            const pl = document.getElementById('bioPunchList');
            const pc = document.getElementById('bioPunchCount');
            if (pc) pc.textContent = punches.length + ' punches today';
            if (pl) {
                pl.innerHTML = punches.length ? punches.slice(0,50).map(p => {
                    const stu = DB.students.find(s => s.id === p.student_id);
                    const name = stu ? stu.fname+' '+(stu.lname||'') : (p.fname ? p.fname+' '+(p.lname||'') : 'ID: '+p.user_id);
                    const col = stu?.color || '#9aa3b8';
                    const av = stu ? (((stu.fname||'?')[0])+((stu.lname||'')[0]||'')).toUpperCase() : '?';
                    const isIn = p.punch_type === 'check_in';
                    const vIcon = (p.verify_type||'').includes('finger')||(p.verify_type||'').includes('fp') ? '🖐️' : '💳';
                    const t = (p.punch_time||'').split(' ')[1]?.slice(0,5)||'';
                    return `<div style="display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid var(--br)">
                        <div style="width:32px;height:32px;border-radius:9px;background:${col};display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0">${av}</div>
                        <div style="flex:1"><div style="font-size:13px;font-weight:700;color:var(--tx)">${name}</div><div style="font-size:10px;color:var(--tx3)">${vIcon} ${p.verify_type||'fingerprint'} · SN: ${p.serial_number}</div></div>
                        <div style="text-align:right"><div style="font-size:12px;font-weight:800;color:${isIn?'var(--em)':'var(--ro)'}">${isIn?'▶ IN':'◀ OUT'}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${t}</div></div>
                    </div>`;
                }).join('') : '<div style="text-align:center;padding:28px;color:var(--tx3);font-size:13px">No biometric punches today</div>';
            }

            // Fee Gate toggle — restore saved state from API
            const feeGateOn = !!res.fee_gate;
            DB.settings = DB.settings || {};
            DB.settings.feeGate = feeGateOn;
            const fgPairs = [
                { cb:'feeGateToggle', sl:'feeGateSlider',    th:'feeGateThumb'     },
                { cb:'settFeeGate',   sl:'settFeeGateSlider', th:'settFeeGateThumb' }
            ];
            fgPairs.forEach(({cb,sl,th}) => {
                const cbEl = document.getElementById(cb); if (cbEl) cbEl.checked = feeGateOn;
                const slEl = document.getElementById(sl);  if (slEl) slEl.style.background = feeGateOn ? 'var(--ac)' : '#e2e8f0';
                const thEl = document.getElementById(th);  if (thEl) thEl.style.transform = feeGateOn ? 'translateX(20px)' : 'translateX(0)';
            });
            const fgs = document.getElementById('feeGateStatus');
            if (fgs) fgs.textContent = feeGateOn ? '🔒 Active — overdue students will be blocked at door' : '🔓 Inactive — all students can enter regardless of fee status';

            // Sidebar badge
            const bioB = document.getElementById('b-bio');
            if (bioB) {
                const online = devices.filter(d=>d.status==='online').length;
                bioB.style.display = online > 0 ? '' : 'none';
                bioB.style.background = '#22c55e';
            }

        } catch(e) { console.warn('loadBiometric failed:', e); }
    }

    async function loadAttBiometric() {
        try {
            const today = new Date().toISOString().split('T')[0];
            const res = await apiGet('get_biometric_punches', { date: today });
            const punches = res.punches || [];
            // Build _bioToday map
            Object.keys(_bioToday).forEach(k => delete _bioToday[k]);
            punches.forEach(p => {
                if (!p.student_id) return;
                if (!_bioToday[p.student_id]) _bioToday[p.student_id] = { in: null, out: null, verify: p.verify_type };
                const t = (p.punch_time||'').split(' ')[1]?.slice(0,5);
                if (p.punch_type === 'check_in' && !_bioToday[p.student_id].in) _bioToday[p.student_id].in = t;
                if (p.punch_type === 'check_out') _bioToday[p.student_id].out = t;
            });
            // Render biometric feed in attendance page
            const el = document.getElementById('bioAttList');
            const cnt = document.getElementById('bioAttCount');
            if (cnt) cnt.textContent = punches.length + ' punches';
            if (el) {
                el.innerHTML = punches.length ? punches.slice(0,30).map(p => {
                    const stu = DB.students.find(s => s.id === p.student_id);
                    const name = stu ? stu.fname+' '+(stu.lname||'') : 'ID: '+p.user_id;
                    const col = stu?.color || '#9aa3b8';
                    const av = stu ? (((stu.fname||'?')[0])+((stu.lname||'')[0]||'')).toUpperCase() : '?';
                    const isIn = p.punch_type === 'check_in';
                    const vIcon = (p.verify_type||'').includes('finger') ? '🖐️' : '💳';
                    const t = (p.punch_time||'').split(' ')[1]?.slice(0,5)||'';
                    return `<div style="display:flex;align-items:center;gap:9px;padding:7px 0;border-bottom:1px solid var(--br)">
                        <div style="width:28px;height:28px;border-radius:8px;background:${col};display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff;flex-shrink:0">${av}</div>
                        <div style="flex:1"><div style="font-size:12px;font-weight:700">${name}</div><div style="font-size:10px;color:var(--tx3)">${vIcon} ${p.verify_type||'fp'}</div></div>
                        <div style="text-align:right"><div style="font-size:11px;font-weight:700;color:${isIn?'var(--em)':'var(--ro)'}">${isIn?'▶ IN':'◀ OUT'}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">${t}</div></div>
                    </div>`;
                }).join('') : '<div style="text-align:center;padding:18px;color:var(--tx3);font-size:12px">No biometric punches yet today</div>';
            }
            // Dot indicator
            const dot = document.getElementById('bioDeviceDot');
            if (dot) dot.style.background = punches.length > 0 ? '#22c55e' : '#e2e8f0';
            // Auto mark present
            Object.keys(_bioToday).forEach(sid => { if (_bioToday[sid].in) DB.attendance[sid] = 'present'; });
        } catch(e) { console.warn('loadAttBiometric failed:', e); }
    }

    async function loadSettingsBio() {
        try {
            const res = await apiGet('get_biometric_devices');
            const devices = res.devices || [];
            const admsUrl = window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '/iclock.php');
            ['admsUrl','settAdmsUrl'].forEach(id => { const e=document.getElementById(id); if(e) e.value=admsUrl; });
            const el = document.getElementById('settBioDevices');
            if (!el) return;
            el.innerHTML = devices.length ? devices.map(d => {
                const on = d.status === 'online';
                return `<div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--br)">
                    <span style="font-size:10px;font-weight:700;padding:3px 8px;border-radius:20px;background:${on?'#dcfce7':'#fee2e2'};border:1px solid ${on?'#a3e8d4':'#fca5a5'};color:${on?'#166634':'#991b1b'}">${on?'🟢 Online':'🔴 Offline'}</span>
                    <div style="flex:1"><div style="font-size:12px;font-weight:700">${d.device_name||d.serial_number}</div><div style="font-size:10px;color:var(--tx3);font-family:var(--fm)">SN: ${d.serial_number} · IP: ${d.ip_address||'—'} · ${d.total_punches||0} punches</div></div>
                </div>`;
            }).join('') : '<div style="font-size:12px;color:var(--tx3);padding:8px 0">No devices connected. Set ADMS URL on device to connect.</div>';
        } catch(e) {}
    }

    async function toggleFeeGate(enabled) {
        const pairs = [
            { cb:'feeGateToggle',  sl:'feeGateSlider',     th:'feeGateThumb'     },
            { cb:'settFeeGate',    sl:'settFeeGateSlider',  th:'settFeeGateThumb' }
        ];
        pairs.forEach(({cb,sl,th}) => {
            const cbEl = document.getElementById(cb); if (cbEl) cbEl.checked = enabled;
            const slEl = document.getElementById(sl);  if (slEl) slEl.style.background = enabled ? 'var(--ac)' : '#e2e8f0';
            const thEl = document.getElementById(th);  if (thEl) thEl.style.transform = enabled ? 'translateX(20px)' : 'translateX(0)';
        });
        const fgs = document.getElementById('feeGateStatus');
        if (fgs) fgs.textContent = enabled ? '🔒 Active — overdue students will be blocked at door' : '🔓 Inactive — all students can enter regardless of fee status';
        try {
            await apiPost('set_fee_gate', { enabled: enabled ? 1 : 0 });
            DB.settings.feeGate = enabled;
            toast(enabled ? '🔒 Fee Gate ON — overdue students blocked' : '🔓 Fee Gate OFF', enabled ? 'wn' : 'ok');
        } catch(e) { toast('Failed to save fee gate setting', 'er'); }
    }

    // ═══ BOOT ═══
    const _tc=document.getElementById('todayChip'); if(_tc) _tc.textContent = new Date().toLocaleDateString('en-IN',{month:'long',year:'numeric'});
    initData();
    loadMyDP();
    loadLogo();
    loadArchivedBadge();

    // ── MARK STUDENT LEFT ─────────────────────────────────────────────────
    let _markLeftStudentId = null;

    function openMarkLeft(id) {
        if (!id) return;
        const s = DB.students.find(x => x.id === id);
        if (!s) return;
        _markLeftStudentId = id;
        const nm = document.getElementById('ml-name');
        if (nm) nm.value = `${s.fname} ${s.lname}`;
        const dt = document.getElementById('ml-date');
        if (dt) dt.value = s.leaveDate || new Date().toISOString().slice(0, 10);
        const re = document.getElementById('ml-reason');
        if (re) re.value = s.leaveReason || '';
        closeM('mStudentProfile');
        openM('mMarkLeft');
    }

    async function saveMarkLeft() {
        if (!_markLeftStudentId) return;
        const leaveDate   = gv('ml-date');
        const leaveReason = gv('ml-reason');
        if (!leaveDate) return toast('Select leave date', 'er');
        const res = await apiPost('mark_student_left', {
            id:           _markLeftStudentId,
            leave_date:   leaveDate,
            leave_reason: leaveReason,
        });
        if (res.error) return toast(res.error, 'er');
        closeM('mMarkLeft');
        toast('Leave date saved!', 'ok');
        await reloadDB();
    }
</script>

<!-- ── MARK LEFT MODAL ──────────────────────────────────────────────── -->
<div class="mo" id="mMarkLeft">
    <div class="md">
        <div class="mh">
            <div class="mt"><span class="mi sm" style="vertical-align:middle;margin-right:6px">logout</span>Mark Student as Left</div>
            <button class="mc" onclick="closeM('mMarkLeft')"><span class="mi sm">close</span></button>
        </div>
        <div class="mb">
            <div style="background:rgba(220,38,38,.07);border:1px solid rgba(220,38,38,.2);border-radius:var(--r2);padding:10px 13px;margin-bottom:14px;font-size:12px;color:#9f1239;line-height:1.5">
                ⚠️ This records the student's leave date. The student stays in the system for records — you can archive them separately if needed.
            </div>
            <div class="fg">
                <div class="fgi full"><label>Student</label><input id="ml-name" readonly style="background:var(--sf2);color:var(--tx2)"></div>
                <div class="fgi"><label>Leave Date <span style="color:var(--ro)">*</span></label><input id="ml-date" type="date"></div>
                <div class="fgi"><label>Reason <span style="font-size:9px;color:var(--tx3);font-weight:400">optional</span></label><input id="ml-reason" placeholder="e.g. Shifted to another city, Course completed"></div>
            </div>
        </div>
        <div class="mf">
            <button class="btn bg" onclick="closeM('mMarkLeft')">Cancel</button>
            <button class="btn" style="background:var(--ro);color:#fff;border-color:var(--ro)" onclick="saveMarkLeft()"><span class="mi sm">logout</span>Confirm Left</button>
        </div>
    </div>
</div>


<div class="cmd-ov" id="cmdOv" onclick="if(event.target===this)closeCmd()">
  <div class="cmd-box" role="dialog" aria-label="Command bar">
    <div class="cmd-in"><span class="mi">search</span><input id="cmdInput" placeholder="Go to a page, run an action, or search students and books…" autocomplete="off"></div>
    <div class="cmd-list" id="cmdList"></div>
    <div class="cmd-foot"><span><kbd>↑</kbd><kbd>↓</kbd>navigate</span><span><kbd>Enter</kbd>open</span><span><kbd>Esc</kbd>close</span></div>
  </div>
</div>
<script>
/* ── Emoji → Material Symbols icon fixer ── */
(function(){
  var MAP = {
    '✏':'edit','📝':'edit_note','✍':'edit_note','💬':'chat','💰':'payments','💵':'payments','🧾':'receipt_long',
    '💳':'credit_card','📱':'smartphone','🏦':'account_balance','📄':'description','✂':'content_cut',
    '📚':'menu_book','📖':'book_2','🔄':'autorenew','🆕':'fiber_new','⚙':'settings','⚠':'warning',
    '✅':'check_circle','✓':'check','✗':'close','❌':'cancel','🎉':'celebration','🚨':'emergency',
    '📢':'campaign','📣':'campaign','📊':'bar_chart','📈':'trending_up','📋':'assignment','📍':'location_on',
    '👤':'person','👥':'group','⚡':'bolt','🚪':'logout','🗑':'delete','💾':'save','🔒':'lock',
    '📡':'wifi_tethering','💡':'lightbulb','📌':'push_pin','📅':'calendar_month','🗓':'calendar_month',
    '🪑':'chair','🎁':'redeem','🏆':'emoji_events','🗄':'inventory_2','👁':'visibility','📤':'upload',
    '📥':'download','🔍':'search','🔎':'search','🆔':'badge','🚫':'block','🔔':'notifications','🔑':'key',
    '🏠':'home','🎓':'school','📷':'photo_camera','⏰':'alarm','📦':'inventory','💼':'work','🔗':'link',
    '📞':'call','🖨':'print','🧮':'calculate','✉':'mail','🛡':'shield','🔁':'sync','🚀':'rocket_launch',
    '🔥':'local_fire_department','👍':'thumb_up','🙏':'volunteer_activism','💻':'computer','🪪':'badge',
    '🌐':'language','📶':'signal_wifi_4_bar','🧹':'cleaning_services','📬':'mail','🕐':'schedule',
    '🛒':'shopping_cart','🙌':'thumb_up','🧑':'person','🪙':'paid','🎯':'target','🧩':'extension'
  };
  var SKIP = {SCRIPT:1,STYLE:1,OPTION:1,TEXTAREA:1,NOSCRIPT:1};
  var RE = /^\s*([\u2700-\u27BF\u2600-\u26FF]|\uD83C[\uDC00-\uDFFF]|\uD83D[\uDC00-\uDFFF]|\uD83E[\uDD00-\uDFFF])[\uFE0F\u20E3\u200D]*\s*/;
  function nameFor(ch){ return MAP[ch] || MAP[ch.replace(/\uFE0F/g,'')] || null; }
  function fixNode(node){
    var txt = node.nodeValue, m = txt.match(RE);
    if(!m) return;
    // leading emoji may be a surrogate pair; take the full first code point
    var lead = txt.trim().codePointAt(0), first = String.fromCodePoint(lead);
    var name = nameFor(first) || (m[1] && nameFor(m[1]));
    if(!name) return;
    var span = document.createElement('span');
    span.className = 'mi ic-emo'; span.setAttribute('aria-hidden','true'); span.textContent = name;
    node.parentNode.insertBefore(span, node);
    node.nodeValue = txt.slice(m[0].length);
  }
  function walk(root){
    var w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
    var list = [], n;
    while((n = w.nextNode())){
      if(!n.nodeValue || !/[\u2600-\u27BF\uD83C-\uD83E]/.test(n.nodeValue)) continue;
      var p = n.parentNode;
      if(!p || SKIP[p.nodeName]) continue;
      if(p.closest && p.closest('[contenteditable="true"]')) continue;
      list.push(n);
    }
    list.forEach(fixNode);
  }
  var pending = false;
  function schedule(){ if(pending) return; pending = true; requestAnimationFrame(function(){ pending = false; walk(document.body); }); }
  function start(){ walk(document.body); new MutationObserver(schedule).observe(document.body, {childList:true, subtree:true, characterData:true}); }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  window.fixEmojiIcons = function(){ walk(document.body); };
})();

/* ── Command bar ── */
(function(){
  var isMac = /Mac|iPhone|iPad/.test(navigator.platform || '');
  var kbd = document.getElementById('cmdKbd'); if(kbd) kbd.textContent = isMac ? '⌘ K' : 'Ctrl K';
  var ov = document.getElementById('cmdOv'), inp = document.getElementById('cmdInput'), list = document.getElementById('cmdList');
  var items = [], sel = 0;

  var ACTIONS = [
    {label:'Enroll new student', icon:'person_add', run:function(){ openM('mEnroll'); }},
    {label:'Collect fee', icon:'payments', run:function(){ openM('mCollectFee'); }},
    {label:'Issue book', icon:'menu_book', run:function(){ openM('mIssueBook'); }},
    {label:'Return book', icon:'assignment_return', run:function(){ openM('mReturnBook'); }},
    {label:'Add book', icon:'library_add', run:function(){ openM('mAddBook'); }},
    {label:'Add expense', icon:'receipt_long', run:function(){ openM('mExpense'); }},
    {label:'Connect WhatsApp', icon:'qr_code_scanner', run:function(){ openM('mWaQR'); }},
    {label:'Send fee reminders', icon:'campaign', run:function(){ if(typeof sendReminders==='function') sendReminders(); }}
  ];

  function pageItems(){
    var seen = {}, out = [];
    document.querySelectorAll('.ni[data-page]').forEach(function(ni){
      var page = ni.getAttribute('data-page'); if(seen[page]) return; seen[page] = 1;
      var ic = ni.querySelector('.mi'); var label = ni.textContent.replace(/\s+/g,' ').trim();
      if(ic) label = label.replace(ic.textContent.trim(), '').trim();
      out.push({group:'Pages', label:label || page, icon:(ic ? ic.textContent.trim() : 'arrow_forward'), run:function(){ ni.click(); }});
    });
    return out;
  }

  function searchItems(q){
    if(!q) return [];
    return [
      {group:'Search', label:'Students matching “'+q+'”', icon:'person_search', run:function(){
        if(typeof navTo==='function') navTo('students');
        var si = document.getElementById('stuSrchInp'); if(si) si.value = q;
        if(typeof stuSrch==='function') stuSrch(q);
      }},
      {group:'Search', label:'Books matching “'+q+'”', icon:'manage_search', run:function(){
        if(typeof navTo==='function') navTo('books');
        if(typeof bkSrch==='function') bkSrch(q);
      }}
    ];
  }

  function build(q){
    q = (q||'').trim();
    var ql = q.toLowerCase();
    var match = function(it){ return !ql || it.label.toLowerCase().indexOf(ql) !== -1; };
    var groups = [
      ['Actions', ACTIONS.filter(match)],
      ['Pages', pageItems().filter(match)],
      ['Search', searchItems(q)]
    ];
    items = [];
    var html = '';
    groups.forEach(function(g){
      if(!g[1].length) return;
      html += '<div class="cmd-grp">'+g[0]+'</div>';
      g[1].forEach(function(it){
        var idx = items.length; items.push(it);
        html += '<div class="cmd-item" data-i="'+idx+'"><span class="mi">'+it.icon+'</span><span>'+escapeHtml(it.label)+'</span></div>';
      });
    });
    if(!items.length) html = '<div class="cmd-empty">No matches. Try a page name, a student name or ID, or a book title.</div>';
    list.innerHTML = html;
    sel = 0; paint();
  }

  function escapeHtml(s){ return String(s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function paint(){
    list.querySelectorAll('.cmd-item').forEach(function(el, i){ el.classList.toggle('sel', i === sel); });
    var cur = list.querySelector('.cmd-item.sel'); if(cur) cur.scrollIntoView({block:'nearest'});
  }
  function runSel(){
    var it = items[sel]; if(!it) return;
    closeCmd();
    setTimeout(function(){ try { it.run(); } catch(e){ console.error(e); } }, 0);
  }

  window.openCmd = function(){ ov.classList.add('show'); inp.value = ''; build(''); setTimeout(function(){ inp.focus(); }, 0); };
  window.closeCmd = function(){ ov.classList.remove('show'); };

  inp.addEventListener('input', function(){ build(inp.value); });
  inp.addEventListener('keydown', function(e){
    if(e.key === 'ArrowDown'){ e.preventDefault(); sel = Math.min(sel+1, items.length-1); paint(); }
    else if(e.key === 'ArrowUp'){ e.preventDefault(); sel = Math.max(sel-1, 0); paint(); }
    else if(e.key === 'Enter'){ e.preventDefault(); runSel(); }
    else if(e.key === 'Escape'){ e.preventDefault(); closeCmd(); }
  });
  list.addEventListener('click', function(e){
    var el = e.target.closest('.cmd-item'); if(!el) return;
    sel = +el.getAttribute('data-i'); runSel();
  });
  list.addEventListener('mousemove', function(e){
    var el = e.target.closest('.cmd-item'); if(!el) return;
    var i = +el.getAttribute('data-i'); if(i !== sel){ sel = i; paint(); }
  });
  document.addEventListener('keydown', function(e){
    if((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k'){
      e.preventDefault();
      if(ov.classList.contains('show')) closeCmd(); else openCmd();
    } else if(e.key === 'Escape' && ov.classList.contains('show')){ closeCmd(); }
  });
})();
</script>

<script>
/* ── Mobile navigation drawer ── */
function isMobileNav(){ return window.matchMedia('(max-width:900px)').matches; }
function toggleMobileNav(force){
    const sb = document.querySelector('.sb'), sc = document.getElementById('sbScrim');
    if(!sb || !sc) return;
    const open = typeof force === 'boolean' ? force : !sb.classList.contains('open');
    sb.classList.toggle('open', open);
    sc.classList.toggle('show', open);
    document.body.style.overflow = open ? 'hidden' : '';
}
function closeMobileNav(){ toggleMobileNav(false); }
function syncNavMode(){
    const sb = document.querySelector('.sb');
    if(!sb) return;
    if(isMobileNav()){
        sb.classList.remove('collapsed');
        closeMobileNav();
    } else {
        closeMobileNav();
        sb.classList.toggle('collapsed', localStorage.getItem('sbCollapsed') === '1');
    }
}
(function(){
    const mq = window.matchMedia('(max-width:900px)');
    if (mq.addEventListener) mq.addEventListener('change', syncNavMode); else mq.addListener(syncNavMode);
    document.addEventListener('keydown', e => { if(e.key === 'Escape') closeMobileNav(); });
    const _navTo = window.navTo;
    window.navTo = function(page){ _navTo(page); if(isMobileNav()) closeMobileNav(); };
    syncNavMode();
})();
</script>

<script>
/* ── Top bar quick actions menu ── */
function toggleQuick(ev){
    ev.stopPropagation();
    const m=document.getElementById('qaMenu'), b=document.getElementById('qaBtn');
    const open=!m.classList.contains('open');
    m.classList.toggle('open',open); b.setAttribute('aria-expanded',open);
}
function closeQuick(){
    const m=document.getElementById('qaMenu'), b=document.getElementById('qaBtn');
    if(!m) return; m.classList.remove('open'); if(b) b.setAttribute('aria-expanded','false');
}
(function(){
    const m=document.getElementById('qaMenu');
    if(!m) return;
    m.addEventListener('click', function(e){
        const it=e.target.closest('button[role="menuitem"]'); if(!it) return;
        closeQuick();
        const modal=it.getAttribute('data-open'), page=it.getAttribute('data-nav');
        setTimeout(function(){
            if(modal) openM(modal);
            else if(page) navTo(page);
        },0);
    });
    document.addEventListener('click', function(e){ if(!e.target.closest('#qaWrap')) closeQuick(); });
    document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeQuick(); });
})();
</script>
</body>
</html>