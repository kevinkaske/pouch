<?php
//Storefront footer: the store's footer text, copyright and contact email
$settings = $application_data['settings'];
?>
	<footer class="store-footer">
		<div class="wrap">
			<?php if($settings['footer_text'] !== ''){ ?><div class="store-footer-text"><?php echo paragraphs($settings['footer_text']); ?></div><?php } ?>
			<p>&copy; <?php echo date('Y'); ?> <?php echo h($settings['store_name']); ?><?php if($settings['contact_email'] !== ''){ ?> · <a href="mailto:<?php echo h($settings['contact_email']); ?>"><?php echo h($settings['contact_email']); ?></a><?php } ?></p>
			<?php if($settings['show_powered_by'] === '1'){ ?><p>Powered by Pouch</p><?php } ?>
		</div>
	</footer>
