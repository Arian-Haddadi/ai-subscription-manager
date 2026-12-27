<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>AI Subscription Manager</title>
<link rel="stylesheet" href="/app.css">
</head>
<body>
<header><div class="bar"><a class="brand" href="/"><span aria-hidden="true">◫</span> AI Subscription Manager</a>
<?php if ($user): ?>
<form method="post" class="inline"><?= token() ?><span><?= h($user['name']) ?> · <?= h($user['role']) ?></span>
<button class="quiet" name="action" value="Logout">Sign out</button></form>
<?php endif ?></div></header>
<main>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif ?>
<?php if ($notice): ?><p role="status"><?= h($notice) ?></p><?php endif ?>
<?php if (!$user): ?>
<section class="panel login"><h1>Sign in</h1><p>Manage requests, costs and renewals.</p>
<form method="post"><?= token() ?>
<label>Username<input name="name" autocomplete="username" maxlength="40" required></label>
<label>Password<input type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
<button>Sign in</button></form></section>
<?php elseif ($current): ?>
<a href="/">← Subscriptions</a>
<h1><?= h($current['product']) ?></h1>
<div class="columns"><section class="panel"><strong><?= h($current['state']) ?></strong>
<p>Requested by <?= h($current['name']) ?> · <?= h($current['currency']) ?> <?= money($current['cents']) ?> · <?= h($current['cycle']) ?></p>
<p><?= h($current['reason']) ?></p>
<?php if ($current['state'] === 'Active'): ?><p>Next renewal <strong><?= h($current['due']) ?></strong></p><?php endif ?>
<?php foreach (options($current, $user) as $action): ?>
<form class="action" method="post"><?= hiddenFields($current) ?>
<?php if (in_array($action, ['Purchase','Renew'], true)): ?>
<p>Record a charge at the approved price. No payment will be sent.</p>
<label>Next renewal date<input type="date" name="due" required></label>
<?php endif ?>
<?php if ($action === 'Decline'): ?><label>Reason for declining<input name="note" required maxlength="240"></label><?php endif ?>
<button name="action" value="<?= $action ?>" class="<?= in_array($action, ['Decline','Cancel','Withdraw']) ? 'quiet' : '' ?>"><?= $action ?></button>
</form>
<?php endforeach ?>
<?php if ($current['owner'] === $user['id'] && $current['state'] === 'Pending'): ?>
<p>A different manager must approve this request.</p>
<?php endif ?>
</section>
<section class="panel"><h2>Charges</h2>
<?php $charges = query($db, 'SELECT * FROM charges WHERE subscription=? ORDER BY id DESC', [$current['id']])->fetchAll(); ?>
<?php if (!$charges): ?><p>No charges recorded.</p><?php endif ?>
<?php foreach ($charges as $charge): ?>
<div class="entry">#<?= $charge['id'] ?> · <?= h($charge['booked']) ?> UTC<br>
<?= h($current['currency']) ?> <?= money($charge['cents']) ?> · <?= $charge['settled'] ? 'Settled ' . h($charge['settled']) . ' UTC' : 'Unsettled' ?>
<?php if (!$charge['settled'] && $user['role'] === 'manager' && $current['owner'] !== $user['id']): ?>
<form method="post"><?= hiddenFields($current) ?><input type="hidden" name="charge" value="<?= $charge['id'] ?>">
<button name="action" value="Settle">Mark settled</button></form>
<?php endif ?></div>
<?php endforeach ?>
<h2>Activity</h2>
<?php foreach (query($db, 'SELECT h.*, u.name FROM history h JOIN users u ON h.actor=u.id WHERE subscription=? ORDER BY h.id DESC', [$current['id']]) as $event): ?>
<div class="entry"><strong><?= h($event['action']) ?></strong> · <?= h($event['name']) ?><br>
<small><?= h($event['created']) ?> UTC</small><br><?= h($event['note']) ?></div>
<?php endforeach ?></section></div>
<?php elseif (isset($_GET['new'])): ?>
<a href="/">← Subscriptions</a>
<section class="panel narrow"><h1>Request a subscription</h1>
<p>Use the total recurring price for all seats. Leave credentials and payment details out.</p>
<form method="post"><?= token() ?>
<label>Product or plan<input name="product" maxlength="80" required value="<?= h(is_string($_POST['product'] ?? null) ? $_POST['product'] : '') ?>"></label>
<label>Business purpose<input name="reason" maxlength="240" required value="<?= h(is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '') ?>"></label>
<label>Price per cycle<input name="price" inputmode="decimal" maxlength="10" required value="<?= h(is_string($_POST['price'] ?? null) ? $_POST['price'] : '') ?>"></label>
<div class="pair">
<?php foreach (['currency'=>['USD','EUR','GBP','CAD','AUD'], 'cycle'=>['Monthly','Annual']] as $key=>$choices): ?>
<label><?= ucfirst($key) ?><select name="<?= $key ?>">
<?php foreach ($choices as $choice): ?><option <?= ($_POST[$key] ?? '') === $choice ? 'selected' : '' ?>><?= $choice ?></option><?php endforeach ?>
</select></label>
<?php endforeach ?></div>
<button name="action" value="Request">Submit request</button></form></section>
<?php else: ?>
<div class="bar"><h1><?= $user['role'] === 'manager' ? 'Team subscriptions' : 'My subscriptions' ?></h1>
<div class="inline"><a href="/?export=csv">Export CSV</a><a class="button" href="/?new=1">New request</a></div></div>
<section class="summary"><div><span>Annualized cost</span>
<?php if (!$totals): ?><strong>—</strong><?php endif ?>
<?php foreach ($totals as $currency=>$total): ?><strong><?= h($currency) ?> <?= money($total) ?></strong><?php endforeach ?>
</div><div><span>Awaiting approval</span><strong><?= $counts['Pending'] ?></strong></div>
<div><span>Due in 30 days or overdue</span><strong><?= $counts['Due'] ?></strong></div></section>
<nav aria-label="Filter subscriptions">
<?php foreach ($counts as $label=>$count): ?>
<a href="/?filter=<?= $label ?>" <?= ($filter ?: 'All') === $label ? 'aria-current="page"' : '' ?>><?= $label ?> · <?= $count ?></a>
<?php endforeach ?></nav>
<section class="panel">
<?php if (!$visible): ?><h2>No subscriptions here yet</h2><p>Start a new request or choose another filter.</p><?php endif ?>
<?php foreach ($visible as $row): ?>
<a class="row" href="/?id=<?= $row['id'] ?>">
<div><strong><?= h($row['product']) ?></strong><small><?= h($row['name']) ?></small></div>
<div><?= h($row['currency']) ?> <?= money($row['cents']) ?><small><?= h($row['cycle']) ?></small></div>
<div><?= h($row['state']) ?><small><?= $row['outstanding'] ? 'Unsettled ' . money($row['outstanding']) : '' ?></small></div>
<div><?= $row['state'] === 'Active' ? ($row['due'] < $today ? 'Overdue ' : 'Renews ') . h($row['due']) : 'View details →' ?></div>
</a>
<?php endforeach ?></section>
<?php endif ?>
</main></body></html>
