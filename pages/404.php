<?php
//Shown for a 404. Self-contained (no database or layout) so it always works,
//and neutral so it suits any store. Set in config/config.php as $config['404_page'].
global $config;
$home = function_exists('appUrl') ? appUrl('/') : '/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Page not found</title>
<style>
	body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; box-sizing: border-box;
		font: 16px/1.5 Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1F2421; background: #fff; }
	main { max-width: 440px; text-align: center; }
	p.code { margin: 0; color: #565F5A; font-size: 14px; font-variant-numeric: tabular-nums; letter-spacing: 0.08em; }
	h1 { margin: 8px 0 12px; font-size: 28px; letter-spacing: -0.01em; }
	a { display: inline-block; margin-top: 8px; padding: 10px 16px; border-radius: 6px; background: #1F2421; color: #fff; text-decoration: none; font-weight: 600; }
	a:focus-visible { outline: 3px solid #3E607B; outline-offset: 2px; }
</style>
</head>
<body>
<main>
	<p class="code">ERROR 404</p>
	<h1>Page not found</h1>
	<p>We couldn't find the page you were looking for. It may have moved, or the link may be wrong.</p>
	<a href="<?php echo htmlspecialchars($home, ENT_QUOTES, 'UTF-8'); ?>">Go to the home page</a>
</main>
</body>
</html>
