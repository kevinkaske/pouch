<?php
$webhook = $view_data['webhook'];
$statuses = array('pending' => array('Waiting', 'badge-pending'), 'delivered' => array('Delivered', 'badge-fulfilled'), 'failed' => array('Failed', 'badge-failed'));
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/api'); ?>">API</a></p>
		<h1>Webhook endpoint</h1>
	</div>
	<form method="post" action="<?php echo appUrl('/admin/api/webhooks/test/'.$webhook['id']); ?>">
		<?php echo csrfField(); ?>
		<button class="button button-secondary" type="submit">Send test event</button>
	</form>
</div>
<div class="webhook-layout">
	<div>
		<section class="card" aria-labelledby="deliveries-heading">
			<h2 id="deliveries-heading">Recent events</h2>
			<?php if(count($view_data['deliveries']) === 0){ ?>
				<p class="muted">Nothing sent yet. Send a test event to check your endpoint.</p>
			<?php }else{ ?>
				<ul class="deliveries">
					<?php foreach($view_data['deliveries'] as $d){ list($label, $class) = $statuses[$d['status']] ?? array($d['status'], ''); ?>
						<li>
							<details>
								<summary>
									<span class="badge <?php echo h($class); ?>"><?php echo h($label); ?></span>
									<code><?php echo h($d['event']); ?></code>
									<span class="muted tabular"><?php echo h(formatDate($d['created_at'])); ?></span>
									<?php if($d['response_code'] !== null){ ?><span class="muted">· HTTP <?php echo (int)$d['response_code']; ?></span><?php } ?>
									<?php if((int)$d['attempts'] > 1){ ?><span class="muted">· <?php echo (int)$d['attempts']; ?> attempts</span><?php } ?>
								</summary>
								<?php if($d['last_error'] !== null && $d['status'] !== 'delivered'){ ?><p class="text-danger"><?php echo h($d['last_error']); ?></p><?php } ?>
								<?php if($d['status'] === 'pending' && $d['next_attempt_at'] !== null && (int)$d['attempts'] > 0){ ?><p class="muted">Next try <?php echo h(formatDate($d['next_attempt_at'])); ?>.</p><?php } ?>
								<pre class="payload"><?php echo h(json_encode(json_decode($d['payload'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></pre>
								<?php if($d['status'] === 'failed'){ ?>
									<form method="post" action="<?php echo appUrl('/admin/api/deliveries/resend/'.$d['id']); ?>">
										<?php echo csrfField(); ?>
										<button class="button button-secondary" type="submit">Send again</button>
									</form>
								<?php } ?>
							</details>
						</li>
					<?php } ?>
				</ul>
			<?php } ?>
		</section>
	</div>
	<div>
		<form class="card" method="post" action="<?php echo appUrl('/admin/api/webhooks/update/'.$webhook['id']); ?>" novalidate>
			<?php echo csrfField(); ?>
			<h2>Settings</h2>
			<?php includePartial('admin_api/_webhook_fields'); ?>
			<button class="button" type="submit">Save endpoint</button>
		</form>
		<section class="card" aria-labelledby="secret-heading">
			<h2 id="secret-heading">Signing secret</h2>
			<p class="muted">Each request has a <code>Pouch-Signature</code> header made with this secret. Check it before trusting an event.</p>
			<details>
				<summary>Show secret</summary>
				<div class="copy-field">
					<label class="visually-hidden" for="secret">Signing secret</label>
					<input id="secret" type="text" value="<?php echo h($webhook['secret']); ?>" readonly data-select-on-focus>
					<button class="button button-secondary" type="button" data-copy="secret">Copy</button>
				</div>
			</details>
		</section>
		<form method="post" action="<?php echo appUrl('/admin/api/webhooks/delete/'.$webhook['id']); ?>" data-confirm="Remove this endpoint? Pouch will stop sending it events.">
			<?php echo csrfField(); ?>
			<button class="button-link danger" type="submit">Remove endpoint</button>
		</form>
	</div>
</div>
