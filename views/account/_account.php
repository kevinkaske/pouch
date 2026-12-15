<?php
$customer = $application_data['customer'];
$c = $view_data['address'];
$e = $view_data['errors'];
$field = function($name, $label, $autocomplete, $optional = false) use ($c, $e){
	return '<div class="field"><label for="field-'.h($name).'">'.h($label).($optional ? ' <span class="muted">(optional)</span>' : '').'</label>'
		.'<input id="field-'.h($name).'" type="'.($name === 'phone' ? 'tel' : 'text').'" name="'.h($name).'" value="'.h($c[$name]).'" autocomplete="'.h($autocomplete).'"'.($optional ? '' : ' required').fieldErrorAttrs($e, $name).'>'
		.fieldError($e, $name).'</div>';
};
$country = $c['country'] !== '' ? $c['country'] : 'US';
$regions = PouchRegions::LIST[$country] ?? null;
?>
<div class="account-header">
	<div>
		<h1>Your account</h1>
		<p class="muted">Signed in as <?php echo h($customer['email']); ?></p>
	</div>
	<form method="post" action="<?php echo appUrl('/account/sign-out'); ?>">
		<?php echo csrfField(); ?>
		<button class="button button-secondary" type="submit">Sign out</button>
	</form>
</div>

<?php if($view_data['has_software']){ ?>
	<section class="account-section" aria-labelledby="library-heading">
		<h2 id="library-heading">Your library</h2>
		<p class="muted">The software you've bought, with every version you can download.</p>
		<p><a class="button" href="<?php echo appUrl('/library'); ?>">Open your library</a></p>
	</section>
<?php } ?>
<section class="account-section" aria-labelledby="orders-heading">
	<h2 id="orders-heading">Orders</h2>
	<?php if(count($view_data['orders']) === 0){ ?>
		<p class="muted">No orders yet. Orders you place with <?php echo h($customer['email']); ?> will show here.</p>
		<p><a class="button" href="<?php echo appUrl('/products'); ?>">Start shopping</a></p>
	<?php }else{ ?>
		<table class="account-orders">
			<thead><tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col" class="num">Total</th></tr></thead>
			<tbody>
				<?php foreach($view_data['orders'] as $o){ ?>
					<tr>
						<td><a href="<?php echo appUrl('/orders/'.$o['access_token']); ?>">Order <?php echo h($o['number']); ?></a></td>
						<td><?php echo h(formatDate($o['created_at'], false)); ?></td>
						<td><?php echo orderStatusBadge($o['status']).refundBadge($o); ?></td>
						<td class="num"><?php echo h(money($o['total_cents'], $o['currency'])); ?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	<?php } ?>
</section>

<section class="account-section" aria-labelledby="address-heading">
	<h2 id="address-heading">Saved address</h2>
	<p class="muted">Filled in for you at checkout.</p>
	<form method="post" action="<?php echo appUrl('/account/update'); ?>" novalidate class="account-form">
		<?php echo csrfField(); ?>
		<?php echo errorSummary($e); ?>
		<div class="field">
			<label for="field-country">Country</label>
			<select id="field-country" name="country" autocomplete="country"<?php echo fieldErrorAttrs($e, 'country'); ?>>
				<?php foreach(PouchCountries::LIST as $code => $name){ ?>
					<option value="<?php echo h($code); ?>"<?php echo $country === $code ? ' selected' : ''; ?>><?php echo h($name); ?></option>
				<?php } ?>
			</select>
			<?php echo fieldError($e, 'country'); ?>
		</div>
		<?php echo $field('customer_name', 'Full name', 'name'); ?>
		<?php echo $field('address_line1', 'Address', 'address-line1'); ?>
		<?php echo $field('address_line2', 'Apartment, suite, etc.', 'address-line2', true); ?>
		<div class="field-row">
			<?php echo $field('city', 'City', 'address-level2'); ?>
			<div class="field">
				<label for="field-region"><?php echo h(PouchRegions::label($country)); ?><?php if($regions === null){ ?> <span class="muted">(optional)</span><?php } ?></label>
				<?php if($regions !== null){ ?>
					<select id="field-region" name="region" autocomplete="address-level1"<?php echo fieldErrorAttrs($e, 'region'); ?>>
						<option value="">Choose…</option>
						<?php foreach($regions as $code => $name){ ?><option value="<?php echo h($code); ?>"<?php echo $c['region'] === $code ? ' selected' : ''; ?>><?php echo h($name); ?></option><?php } ?>
					</select>
				<?php }else{ ?>
					<input id="field-region" type="text" name="region" value="<?php echo h($c['region']); ?>" autocomplete="address-level1"<?php echo fieldErrorAttrs($e, 'region'); ?>>
				<?php } ?>
				<?php echo fieldError($e, 'region'); ?>
			</div>
			<?php echo $field('postal_code', 'Postal code', 'postal-code'); ?>
		</div>
		<?php echo $field('phone', 'Phone', 'tel', true); ?>
		<p class="muted">Changed country? Save, and the state or province list updates.</p>
		<button class="button" type="submit">Save address</button>
	</form>
</section>

<section class="account-section" aria-labelledby="delete-heading">
	<h2 id="delete-heading">Delete account</h2>
	<p class="muted">Removes your account and saved address. The store keeps records of your orders, and you can still check out as a guest.</p>
	<form method="post" action="<?php echo appUrl('/account/delete'); ?>" data-confirm="Delete your account?">
		<?php echo csrfField(); ?>
		<button class="button button-secondary" type="submit">Delete my account</button>
	</form>
</section>
