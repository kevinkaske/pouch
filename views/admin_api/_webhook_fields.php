<?php
$e = $view_data['errors'];
$f = $view_data['fields'];
?>
<?php echo errorSummary($e); ?>
<div class="field">
	<label for="field-url">Endpoint URL</label>
	<span class="hint">The address on your server or service that receives events. It must use https://.</span>
	<input id="field-url" type="url" name="url" value="<?php echo h($f['url']); ?>" maxlength="500" placeholder="https://example.com/pouch-webhooks"<?php echo fieldErrorAttrs($e, 'url'); ?>>
	<?php echo fieldError($e, 'url'); ?>
</div>
<fieldset class="field">
	<legend>Events</legend>
	<?php echo fieldError($e, 'events'); ?>
	<?php foreach(PouchWebhooks::EVENTS as $event => $label){ $fid = 'event-'.str_replace('.', '-', $event); ?>
		<div class="check">
			<input id="<?php echo h($fid); ?>" type="checkbox" name="events[]" value="<?php echo h($event); ?>"<?php echo in_array($event, $f['events'], true) ? ' checked' : ''; ?>>
			<label for="<?php echo h($fid); ?>"><code><?php echo h($event); ?></code> <span class="hint"><?php echo h($label); ?></span></label>
		</div>
	<?php } ?>
</fieldset>
