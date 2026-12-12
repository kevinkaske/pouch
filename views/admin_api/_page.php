<?php
$e = $view_data['errors'];
$kf = $view_data['key_fields'];
$new_key = $view_data['new_key'];
$counts = $view_data['counts'];
?>
<div class="page-header">
	<h1>API</h1>
</div>
<p class="page-intro muted">Connect other apps and services to your store. They use an API key to read and change products, stock, orders and customers, and webhooks to hear about new orders and stock changes as they happen. See <code>docs/API.md</code> for the details developers need.</p>

<section class="card" aria-labelledby="keys-heading">
	<h2 id="keys-heading">API keys</h2>
	<p class="muted">The API is at <code><?php echo h($view_data['api_url']); ?></code>. Send a key as <code>Authorization: Bearer &lt;key&gt;</code>. Anyone with a key can see every order and customer, so keep keys secret and delete ones you no longer use.</p>
	<?php if($new_key){ ?>
		<div class="new-key" role="status">
			<p><strong>Copy your new key now.</strong> For your security it isn't stored, so you won't see it again.</p>
			<div class="copy-field">
				<label class="visually-hidden" for="new-key">New API key</label>
				<input id="new-key" type="text" value="<?php echo h($new_key['token']); ?>" readonly data-select-on-focus>
				<button class="button button-secondary" type="button" data-copy="new-key">Copy</button>
			</div>
		</div>
	<?php } ?>
	<?php if(count($view_data['keys']) > 0){ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Name</th><th scope="col">Key</th><th scope="col">Access</th><th scope="col">Last used</th><th scope="col">Made by</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
				<tbody>
					<?php foreach($view_data['keys'] as $key){ ?>
						<tr>
							<td><?php echo h($key['name']); ?></td>
							<td><code><?php echo h($key['token_prefix']); ?>…</code></td>
							<td><?php echo h(PouchApiKeys::ACCESS[$key['access']] ?? $key['access']); ?></td>
							<td class="tabular"><?php echo $key['last_used_at'] ? h(formatDate($key['last_used_at'])) : '<span class="muted">Never</span>'; ?></td>
							<td><?php echo $key['admin_name'] !== null ? h($key['admin_name']) : '<span class="muted">Removed admin</span>'; ?><br><span class="muted"><?php echo h(formatDate($key['created_at'], false)); ?></span></td>
							<td class="num">
								<form method="post" action="<?php echo appUrl('/admin/api/keys/delete/'.$key['id']); ?>" data-confirm="Delete the key “<?php echo h($key['name']); ?>”? Anything using it will stop working at once.">
									<?php echo csrfField(); ?>
									<button class="button-link danger" type="submit">Delete<span class="visually-hidden"> <?php echo h($key['name']); ?></span></button>
								</form>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
	<form class="new-key-form" method="post" action="<?php echo appUrl('/admin/api/keys/create'); ?>" novalidate>
		<?php echo csrfField(); ?>
		<h3>Make a key</h3>
		<?php echo errorSummary($e); ?>
		<div class="field">
			<label for="field-name">Name</label>
			<span class="hint">What will use it, such as “Accounting sync”.</span>
			<input id="field-name" type="text" name="name" value="<?php echo h($kf['name']); ?>" maxlength="80" style="max-width: 360px"<?php echo fieldErrorAttrs($e, 'name'); ?>>
			<?php echo fieldError($e, 'name'); ?>
		</div>
		<fieldset class="field">
			<legend>Access</legend>
			<?php echo fieldError($e, 'access'); ?>
			<div class="check"><input id="access-read" type="radio" name="access" value="read"<?php echo $kf['access'] === 'read' ? ' checked' : ''; ?>><label for="access-read">Read only <span class="hint">Can look up products, stock, orders and customers.</span></label></div>
			<div class="check"><input id="access-write" type="radio" name="access" value="write"<?php echo $kf['access'] === 'write' ? ' checked' : ''; ?>><label for="access-write">Read and write <span class="hint">Can also add and change products, change stock and fulfill orders.</span></label></div>
		</fieldset>
		<button class="button" type="submit">Make key</button>
	</form>
</section>

<section class="card" aria-labelledby="webhooks-heading">
	<div class="card-header">
		<h2 id="webhooks-heading">Webhooks</h2>
		<a class="button button-secondary" href="<?php echo appUrl('/admin/api/webhooks/new'); ?>">Add endpoint</a>
	</div>
	<p class="muted">Pouch sends a signed POST request to each endpoint when the events it listens for happen, and retries for about 14 hours if it doesn't get through.</p>
	<?php if(count($view_data['webhooks']) === 0){ ?>
		<p>No endpoints yet.</p>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Endpoint</th><th scope="col">Events</th><th scope="col">Last 7 days</th></tr></thead>
				<tbody>
					<?php foreach($view_data['webhooks'] as $webhook){ $c = $counts[(int)$webhook['id']] ?? array(); ?>
						<tr>
							<td><a href="<?php echo appUrl('/admin/api/webhooks/'.$webhook['id']); ?>"><?php echo h($webhook['url']); ?></a></td>
							<td><?php echo h(implode(', ', PouchWebhooks::events($webhook))); ?></td>
							<td class="tabular">
								<?php echo (int)($c['delivered'] ?? 0); ?> delivered<?php if(!empty($c['pending'])){ ?>, <?php echo (int)$c['pending']; ?> waiting<?php } ?><?php if(!empty($c['failed'])){ ?>, <strong class="text-danger"><?php echo (int)$c['failed']; ?> failed</strong><?php } ?>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</section>
