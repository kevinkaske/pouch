<?php
//The cart for other pages of the same site: JSON for public/embed.js, and the
///buy links it improves. Browsers only let pages on this site's own address read
//these, as they send no CORS headers and the session cookie stays on this site.
class EmbedController extends ApplicationController{
	public $post_only_actions = array('add', 'update');

	//GET /embed/cart
	function cart(){
		$this->reply();
	}

	//POST /embed/add with product (its slug), and optionally variant (an id) and quantity
	function add(){
		$product = PouchEmbed::product($this->db, $_POST['product'] ?? null);
		if($product === null){
			$this->reply('That product is no longer available.', 404);
		}
		$variant = ctype_digit((string)($_POST['variant'] ?? '')) ? (int)$_POST['variant'] : null;
		$page = PouchEmbed::needsItsPage($product, $variant);
		if($page !== null){
			$this->send(array('redirect' => appUrl($page)));
		}
		$error = PouchEmbed::add($this->db, PouchCart::fromSession(), $product, $variant, (int)($_POST['quantity'] ?? 1));
		$this->reply($error, $error === null ? 200 : 409);
	}

	//POST /embed/update with key (a line's) and quantity; 0 removes it
	function update(){
		$quantity = (string)($_POST['quantity'] ?? '');
		if(is_string($_POST['key'] ?? null) && ctype_digit($quantity)){
			PouchCart::fromSession()->set($_POST['key'], (int)$quantity);
		}
		$this->reply();
	}

	//GET /buy/{product slug}, with ?variant={id}: a link that puts a product in the
	//cart and goes to checkout, for pages without the script and for emails. It only
	//adds what isn't in the cart yet, so loading it again changes nothing.
	function buy(){
		header('Cache-Control: no-store');
		header('X-Robots-Tag: noindex');
		$product = PouchEmbed::product($this->db, rawurldecode((string)$this->id));
		if($product === null){
			$this->notFound();
		}
		$variant = ctype_digit((string)($this->query_string['variant'] ?? '')) ? (int)$this->query_string['variant'] : null;
		$page = PouchEmbed::needsItsPage($product, $variant);
		if($page !== null){
			$this->redirect($page);
		}
		$cart = PouchCart::fromSession();
		if(!isset($cart->items()[PouchCart::key($product['id'], PouchVariants::hasOptions($product) ? $variant : null)])){
			$error = PouchEmbed::add($this->db, $cart, $product, $variant);
			if($error !== null){
				flash('error', $error);
				$this->redirect('/products/'.$product['slug']);
			}
		}
		//With other things in it, the cart is worth a look first
		$this->redirect(count($cart->items()) > 1 ? '/cart' : '/checkout');
	}

	private function reply($error = null, $status = 200){
		$theme = PouchThemes::active($this->settings, $this->config['pouch_themes_dir']);
		$colors = array();
		foreach(array('light', 'dark') as $mode){
			$colors[$mode] = PouchThemes::colorTokens($theme, PouchThemes::colors($theme, $this->settings, $mode), $mode);
		}
		$this->send(PouchEmbed::cart($this->db, PouchCart::fromSession(), $this->settings) + array(
			'error' => $error,
			'csrf_token' => csrfToken(),
			'color_mode' => PouchThemes::mode($this->settings)[0],
			'colors' => $colors,
		), $status);
	}

	private function send(array $data, $status = 200){
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		$this->halt($status, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
	}
}
?>
