<?php
$f = $view_data['fields'];
$e = $view_data['errors'];
$text = function($name, $label, $hint, $attrs = '') use ($f, $e){
	return '<div class="field"><label for="field-'.$name.'">'.h($label).'</label>'
		.($hint !== '' ? '<span class="hint">'.h($hint).'</span>' : '')
		.'<input id="field-'.$name.'" type="text" name="'.$name.'" value="'.h($f[$name]).'"'.$attrs.fieldErrorAttrs($e, $name).'>'
		.fieldError($e, $name).'</div>';
};
//CSS custom properties for a style attribute
$tokenStyle = function(array $tokens){
	$rules = array();
	foreach($tokens as $name => $value){
		$rules[] = $name.': '.$value;
	}
	return h(implode('; ', $rules));
};
$chosen = $view_data['themes'][$f['store_theme']];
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
				<?php foreach($view_data['themes'] as $id => $theme){ $tokens = $theme['layout_tokens'] + $theme['light_tokens']; ?>
					<label class="theme-choice" for="field-store_theme-<?php echo h($id); ?>">
						<input id="field-store_theme-<?php echo h($id); ?>" type="radio" name="store_theme" value="<?php echo h($id); ?>"<?php echo $f['store_theme'] === $id ? ' checked' : ''; ?>>
						<span class="theme-swatch theme-swatch-<?php echo h($theme['base']); ?>" aria-hidden="true" style="background: <?php echo h($tokens['--store-background']); ?>; --swatch-radius: <?php echo h($tokens['--store-radius']); ?>; --swatch-surface: <?php echo h($tokens['--store-surface']); ?>; --swatch-accent: <?php echo h($tokens['--store-accent']); ?>; --swatch-text: <?php echo h($tokens['--store-text']); ?>; font-family: <?php echo h($tokens['--store-heading-font']); ?>">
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
	<section class="card" aria-labelledby="colors-heading" data-theme-colors>
		<h2 id="colors-heading">Colors</h2>
		<p class="muted">Each theme keeps its own light and dark colors. Pouch works out the rest (muted text, panels and borders) from these, and checks that everything stays easy to read. Your logo, a logo for dark mode and your tab icon are on the <a href="<?php echo appUrl('/admin/settings'); ?>">Settings</a> page.</p>
		<fieldset class="field">
			<legend>Color mode</legend>
			<span class="hint">Which colors shoppers see.</span>
			<?php foreach(PouchThemes::MODES as $mode => $label){ ?>
				<div class="check"><input id="field-store_color_mode-<?php echo $mode; ?>" type="radio" name="store_color_mode" value="<?php echo $mode; ?>"<?php echo $f['store_color_mode'] === $mode ? ' checked' : ''; ?>><label for="field-store_color_mode-<?php echo $mode; ?>"><?php echo h($label); ?><?php if($mode === 'auto'){ ?> <span class="muted">(light or dark, as their phone or computer is set)</span><?php } ?></label></div>
			<?php } ?>
			<div class="check" style="margin-top: var(--space-3)"><input id="field-store_color_switch" type="checkbox" name="store_color_switch" value="1"<?php echo $f['store_color_switch'] === '1' ? ' checked' : ''; ?>><label for="field-store_color_switch">Show a light/dark switch in the store's header</label></div>
			<span class="hint check-hint">Shoppers' choice is remembered on their device.</span>
		</fieldset>
		<input type="hidden" name="colors_theme" value="<?php echo h($chosen['id']); ?>">
		<div class="theme-colors">
			<div>
				<?php foreach($view_data['themes'] as $id => $theme){ $is_chosen = $id === $chosen['id']; $errors = $is_chosen ? $e : array(); $suffix = $is_chosen ? '' : '-'.$id; ?>
					<div data-colors-for="<?php echo h($id); ?>" data-layout="<?php echo h(json_encode($theme['layout_tokens'])); ?>"<?php echo $is_chosen ? '' : ' hidden'; ?>>
						<?php if($theme['lock_colors']){ ?>
							<p class="muted"><?php echo h($theme['name']); ?> sets its own colors, so they can't be changed here.</p>
						<?php }else{ ?>
							<?php foreach(array('light' => array('colors', 'color_', 'Light colors'), 'dark' => array('dark_colors', 'dark_color_', 'Dark colors')) as $mode => list($input_name, $prefix, $legend)){ ?>
								<fieldset class="theme-palette" data-palette="<?php echo $mode; ?>" data-defaults="<?php echo h(json_encode(array_map(function($field){ return $field['default']; }, $theme[$mode.'_fields']))); ?>" data-tokens="<?php echo h(json_encode($theme[$mode.'_tokens'])); ?>">
									<legend><?php echo $legend; ?></legend>
									<?php foreach($theme[$mode.'_fields'] as $name => $field){ $key = $prefix.$name; $field_id = 'field-'.$key.$suffix; $value = $theme[$mode.'_colors'][$name]; ?>
										<div class="field">
											<label for="<?php echo h($field_id); ?>"><?php echo h($field['label']); ?></label>
											<?php if($field['hint'] !== '' && $mode === 'light'){ ?><span class="hint"><?php echo h($field['hint']); ?></span><?php } ?>
											<div class="color-input">
												<input type="color" value="<?php echo h(PouchColor::normalize($value) ?? $field['default']); ?>" aria-label="Pick <?php echo h(strtolower($field['label'])); ?> (<?php echo $mode; ?>)" data-color-picker hidden<?php echo $is_chosen ? '' : ' disabled'; ?>>
												<input id="<?php echo h($field_id); ?>" type="text" name="<?php echo $input_name; ?>[<?php echo h($name); ?>]" value="<?php echo h($value); ?>" data-color="<?php echo h($name); ?>" pattern="#?[0-9A-Fa-f]{6}" maxlength="7" spellcheck="false" autocomplete="off"<?php echo fieldErrorAttrs($errors, $key); ?><?php echo $is_chosen ? '' : ' disabled'; ?>>
											</div>
											<?php echo fieldError($errors, $key); ?>
										</div>
									<?php } ?>
									<button class="button button-secondary" type="button" data-reset-colors hidden>Reset to <?php echo h($theme['name']); ?>'s <?php echo $mode; ?> colors</button>
								</fieldset>
							<?php } ?>
						<?php } ?>
					</div>
				<?php } ?>
			</div>
			<figure class="theme-preview-figure">
				<div class="theme-preview-modes" role="group" aria-label="Preview" hidden>
					<button class="button button-secondary" type="button" data-preview-mode="light" aria-pressed="true">Light</button>
					<button class="button button-secondary" type="button" data-preview-mode="dark" aria-pressed="false">Dark</button>
				</div>
				<div class="theme-preview theme-preview-<?php echo h($chosen['base']); ?>" data-theme-preview aria-hidden="true" style="<?php echo $tokenStyle($chosen['layout_tokens'] + $chosen['light_tokens']); ?>">
					<div class="tp-header"><span class="tp-name"><?php echo h($f['store_name']); ?></span><span class="tp-nav">Shop all</span><span class="tp-cart">Cart <span class="tp-count">2</span></span></div>
					<div class="tp-main">
						<div class="tp-card"><div class="tp-image"></div><div class="tp-title">Canvas tote</div><div class="tp-price">$28.00 <s>$34.00</s></div><div class="tp-muted">Only 3 left</div></div>
						<div class="tp-detail">
							<div class="tp-heading">New arrivals</div>
							<p>Made by hand in small batches. <span class="tp-link">Read our story</span></p>
							<span class="tp-input">Email address</span>
							<span class="tp-button">Add to cart</span>
						</div>
					</div>
				</div>
				<figcaption class="hint">Preview</figcaption>
			</figure>
		</div>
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
		<?php echo storeImageField($f['hero_image'], 'hero_image', 'hero_image_file', 'Banner image', 'Shown beside the text, cropped to 4:3. Up to 5 MB.', $e); ?>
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
