<?php
$f = $view_data['fields'];
$e = $view_data['errors'];
$text = function($name, $label, $hint, $attrs = '') use ($f, $e){
	return '<div class="field"><label for="field-'.$name.'">'.h($label).'</label>'
		.($hint !== '' ? '<span class="hint">'.h($hint).'</span>' : '')
		.'<input id="field-'.$name.'" type="text" name="'.$name.'" value="'.h($f[$name]).'"'.$attrs.fieldErrorAttrs($e, $name).'>'
		.fieldError($e, $name).'</div>';
};
//Current image, a file field and a remove box
$image = function($setting, $field, $label, $hint) use ($f, $e){
	$html = '<div class="field"><label for="field-'.$field.'">'.h($label).'</label><span class="hint">'.h($hint).'</span>';
	if($f[$setting] !== ''){
		$html .= '<img class="theme-image-preview" src="'.h(appUrl('/'.$f[$setting])).'" alt="Current '.h(strtolower($label)).'">';
	}
	$html .= '<input id="field-'.$field.'" type="file" name="'.$field.'" accept="image/jpeg,image/png,image/webp,image/gif"'.fieldErrorAttrs($e, $field).'>'.fieldError($e, $field);
	if($f[$setting] !== ''){
		$html .= '<div class="check"><input id="field-remove_'.$setting.'" type="checkbox" name="remove_'.$setting.'" value="1"><label for="field-remove_'.$setting.'">Remove the '.h(strtolower($label)).'</label></div>';
	}
	return $html.'</div>';
};
?>
<div class="page-header">
	<h1>Theme</h1>
	<a class="button button-secondary" href="<?php echo appUrl('/'); ?>" target="_blank" rel="noopener">View store<span class="visually-hidden"> (opens in a new tab)</span></a>
</div>
<form method="post" action="<?php echo appUrl('/admin/theme/update'); ?>" enctype="multipart/form-data" novalidate style="max-width: 820px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<section class="card" aria-labelledby="theme-heading">
		<h2 id="theme-heading">Theme</h2>
		<fieldset class="field">
			<legend class="visually-hidden">Theme</legend>
			<?php echo fieldError($e, 'store_theme'); ?>
			<div class="theme-choices">
				<?php foreach($view_data['themes'] as $id => $theme){ $tokens = $theme['tokens'] + array('--store-background' => '#FFFFFF', '--store-surface' => '#F6F6F4', '--store-radius' => '8px', '--store-heading-font' => 'inherit'); ?>
					<label class="theme-choice" for="field-store_theme-<?php echo h($id); ?>">
						<input id="field-store_theme-<?php echo h($id); ?>" type="radio" name="store_theme" value="<?php echo h($id); ?>"<?php echo $f['store_theme'] === $id ? ' checked' : ''; ?>>
						<span class="theme-swatch theme-swatch-<?php echo h($theme['base']); ?>" aria-hidden="true" style="background: <?php echo h($tokens['--store-background']); ?>; --swatch-radius: <?php echo h($tokens['--store-radius']); ?>; --swatch-surface: <?php echo h($tokens['--store-surface']); ?>; --swatch-accent: <?php echo h($f['store_accent']); ?>; font-family: <?php echo h($tokens['--store-heading-font']); ?>">
							<span class="swatch-title">Aa</span><span class="swatch-bar"></span><span class="swatch-card"></span><span class="swatch-card"></span>
						</span>
						<span class="theme-name"><?php echo h($theme['name']); ?><?php if($theme['dir'] !== null){ ?> <span class="badge">Developer theme</span><?php } ?></span>
						<span class="hint"><?php echo h($theme['description']); ?></span>
					</label>
				<?php } ?>
			</div>
		</fieldset>
		<p class="muted">Developers can add their own themes, and change any storefront page, from the <code>themes/</code> folder. See docs/THEMES.md.</p>
	</section>
	<section class="card" aria-labelledby="brand-heading">
		<h2 id="brand-heading">Brand</h2>
		<?php echo $text('store_accent', 'Accent color', 'Used for buttons and links. Must be dark enough for white text.', ' pattern="#[0-9A-Fa-f]{6}" maxlength="7" style="max-width: 160px"'); ?>
		<?php echo $image('store_logo', 'logo', 'Logo', 'Shown in place of your store name in the store header and in emails, up to 44 pixels tall. A PNG with a transparent background works best. Up to 5 MB.'); ?>
	</section>
	<section class="card" aria-labelledby="hero-heading">
		<h2 id="hero-heading">Homepage banner</h2>
		<p class="muted">Left blank, the banner shows your store name and tagline.</p>
		<?php echo $text('hero_heading', 'Heading', 'Up to 80 characters.'); ?>
		<div class="field">
			<label for="field-hero_text">Text</label>
			<span class="hint">Up to 200 characters.</span>
			<textarea id="field-hero_text" class="short" name="hero_text" rows="2"<?php echo fieldErrorAttrs($e, 'hero_text'); ?>><?php echo h($f['hero_text']); ?></textarea>
			<?php echo fieldError($e, 'hero_text'); ?>
		</div>
		<?php echo $text('hero_button', 'Button label', 'Links to all products, such as "Shop the collection". Leave blank for no button.', ' style="max-width: 360px"'); ?>
		<?php echo $image('hero_image', 'hero_image_file', 'Banner image', 'Shown beside the text, cropped to 4:3. Up to 5 MB.'); ?>
	</section>
	<section class="card" aria-labelledby="footer-heading">
		<h2 id="footer-heading">Footer</h2>
		<div class="field">
			<label for="field-footer_text">Footer text</label>
			<span class="hint">Opening hours, returns policy, a short note. Up to 300 characters.</span>
			<textarea id="field-footer_text" class="short" name="footer_text" rows="3"<?php echo fieldErrorAttrs($e, 'footer_text'); ?>><?php echo h($f['footer_text']); ?></textarea>
			<?php echo fieldError($e, 'footer_text'); ?>
		</div>
		<div class="field check">
			<input id="field-show_powered_by" type="checkbox" name="show_powered_by" value="1"<?php echo $f['show_powered_by'] === '1' ? ' checked' : ''; ?>>
			<label for="field-show_powered_by">Show “Powered by Pouch” in the footer</label>
		</div>
	</section>
	<button class="button" type="submit">Save theme</button>
</form>
