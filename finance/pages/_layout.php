<?php
$menu = [
    ['/', 'Tableau de bord', 'home', 'dash'], ['/reservations', 'Réservations & transactions', 'cal', 'bookings'], ['/paiements', 'Paiements', 'card', 'payments'],
    ['/commissions', 'Commissions', 'pct', 'commissions'], ['/garantie-dommage', 'Garantie Dommage', 'shield', 'garantie'],
    ['/remboursements', 'Annulations & remboursements', 'undo', 'refunds_lite'], ['/paiements-a-valider', 'Paiements à valider', 'doc', 'payouts'], ['/reversements', 'Reversements prestataires', 'swap', 'payouts'],
    ['/grand-livre', 'Grand livre', 'book', 'ledger'], ['/depenses', 'Dépenses', 'db', 'expenses'], ['/facturation', 'Facturation', 'doc', 'invoices'],
    ['/rapports', 'Rapports & prévisions', 'chart', 'reports'], ['/parametres', 'Paramètres', 'gear', '*'],
];
$per = period();
?><!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive"><title><?= e($title) ?></title><link rel="icon" href="data:,">
<link rel="stylesheet" href="/assets/css/fin.css?v=3"></head>
<body><div class="app">
<aside class="side" id="side">
  <div class="brand"><img src="/assets/img/logo.svg" alt="" width="44" height="44"><div><b>Chap<span>Tarif</span></b><i>Finance</i></div></div>
  <nav>
  <?php foreach ($menu as [$href, $label, $ic, $perm]): if (!can($perm) && !($perm === 'refunds_lite' && can('refunds'))) continue; ?>
    <a href="<?= $href ?>" class="<?= $nav === $href ? 'on' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span><?php if ($href === '/paiements-a-valider'): $pqn = (int) sval("SELECT COUNT(*) FROM transactions WHERE type = 'REVERSEMENT' AND status IN ('A_VALIDER_GESTION','A_VALIDER_FINANCE','A_VIRER')"); if ($pqn): ?><em class="nbadge"><?= $pqn ?></em><?php endif; endif; ?></a>
  <?php endforeach ?>
  </nav>
  <div class="wave"></div>
</aside>
<div class="main">
  <header class="top">
    <button class="burger" onclick="document.getElementById('side').classList.toggle('open')" aria-label="Menu">☰</button>
    <div class="ttl"><h1><?= e($title) ?></h1><?php if (!empty($GLOBALS['subtitle'])): ?><p><?= e($GLOBALS['subtitle']) ?></p><?php endif ?></div>
    <div class="tools">
      <span class="chip">Côte d’Ivoire (FCFA)</span>
      <?php if (!empty($GLOBALS['period_picker'])): ?>
      <form method="get" class="chip"><input type="month" name="m" value="<?= e($per['m']) ?>" onchange="this.form.submit()" max="<?= date('Y-m') ?>"></form>
      <?php endif ?>
      <span class="who"><?= icon('user') ?><span><b><?= e($_SESSION['u']['name']) ?></b><i><?= e(ROLES[$_SESSION['u']['role']][0]) ?></i></span></span>
      <a class="out" href="/deconnexion">Quitter</a>
    </div>
  </header>
<?php if (can('payouts')): $pqF = sall("SELECT id, status FROM transactions WHERE type = 'REVERSEMENT' AND status IN ('A_VALIDER_GESTION','A_VALIDER_FINANCE','A_VIRER') ORDER BY id"); if ($pqF):
    $maxId = (int) end($pqF)['id']; $seen = (int) (fval("SELECT v FROM fin_settings WHERE k = 'notified_pq'") ?: 0);
    if ($maxId > $seen) { // nouveau paiement transmis par Gestion : alerte e-mail aux Super Admin (une seule fois)
        fq(fin()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? "INSERT INTO fin_settings (k, v) VALUES ('notified_pq', ?) ON CONFLICT (k) DO UPDATE SET v = EXCLUDED.v" : "INSERT OR REPLACE INTO fin_settings (k, v) VALUES ('notified_pq', ?)", [(string) $maxId]);
        notify_admins('Nouveau paiement à valider', count($pqF) . ' paiement(s) sont dans le circuit de versement (ChapTarif Finance › Paiements à valider).');
    } ?>
<a href="/paiements-a-valider" style="display:block;background:#FDECEC;border:1.5px solid #E5484D;color:#B42318;font-weight:700;padding:12px 16px;margin:12px 16px 0;border-radius:14px;text-decoration:none">🔔 <?= count($pqF) ?> paiement(s) à valider<?php $nF = count(array_filter($pqF, fn($x) => $x['status'] === 'A_VALIDER_FINANCE')); ?> (<?= $nF ?> en attente de la Finance) — Ouvrir la liste →</a>
<?php endif; endif; ?>
  <main class="body"><?= $content ?></main>
</div></div>
<script>
// Déconnexion automatique après inactivité (en plus du contrôle serveur)
(function(){var m=<?= max(1, (int) env('FIN_IDLE_MIN', '15')) ?>*60000,t;function r(){clearTimeout(t);t=setTimeout(function(){location.href='/deconnexion'},m)}
['click','keydown','touchstart','mousemove'].forEach(function(e){addEventListener(e,r,{passive:true})});r()})();
</script>
</body></html>
