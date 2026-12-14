<?php
//Wraps every HTML email. Inline styles only: many email apps ignore <style>.
$accent = PouchColor::normalize($settings['store_accent']) ?? '#3E607B';
//Emails are white, so a light accent (from a dark store) isn't used for link text
$link = PouchColor::contrastRatio($accent, '#FFFFFF') >= 4.5 ? $accent : '#1F2421';
$logo = PouchStoreImages::emailLogo($settings, ROOT.'/public');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($subject); ?></title>
</head>
<body style="margin:0;padding:0;background:#F6F6F4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F6F4;">
<tr><td align="center" style="padding:32px 16px;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border:1px solid #DCDFDC;border-radius:8px;">
		<tr><td style="padding:24px 32px;border-bottom:1px solid #DCDFDC;font:700 20px/1.2 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#1F2421;">
			<?php if($logo !== null){ ?><img src="<?php echo h($logo[0]); ?>" width="<?php echo $logo[1]; ?>" height="<?php echo $logo[2]; ?>" alt="<?php echo h($settings['store_name']); ?>" style="display:block;border:0;width:<?php echo $logo[1]; ?>px;height:<?php echo $logo[2]; ?>px;"><?php }else{ echo h($settings['store_name']); } ?>
		</td></tr>
		<tr><td style="padding:24px 32px;font:16px/1.5 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#1F2421;">
			<?php echo str_replace(array('{{accent}}', '{{accent_text}}', '{{link}}'), array(h($accent), h(PouchColor::textOn($accent)), h($link)), $body); ?>
		</td></tr>
	</table>
	<p style="margin:16px 0 0;font:13px/1.5 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#565F5A;">
		<?php echo h($settings['store_name']); ?><?php if($settings['contact_email'] !== ''){ ?> · <?php echo h($settings['contact_email']); ?><?php } ?>
	</p>
</td></tr>
</table>
</body>
</html>
