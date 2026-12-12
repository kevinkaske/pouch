<?php
use PHPUnit\Framework\TestCase;

final class CartTest extends TestCase{
	public function testAddsAndMergesQuantities(): void{
		$items = array();
		$cart = new PouchCart($items);
		$this->assertTrue($cart->add(5, 2));
		$this->assertTrue($cart->add('5', 3));
		$this->assertSame(array(5 => 5), $items, 'changes are written through to the session array');
		$this->assertSame(5, $cart->count());
	}

	public function testRejectsBadInputAndCapsQuantity(): void{
		$items = array();
		$cart = new PouchCart($items);
		$this->assertFalse($cart->add(0, 1));
		$this->assertFalse($cart->add(3, 0));
		$this->assertFalse($cart->add(3, -4));
		$cart->add(3, 500);
		$this->assertSame(PouchCart::MAX_QUANTITY, $items[3]);
	}

	public function testLimitsNumberOfLines(): void{
		$items = array();
		$cart = new PouchCart($items);
		for($i = 1; $i <= PouchCart::MAX_LINES; $i++){
			$this->assertTrue($cart->add($i, 1));
		}
		$this->assertFalse($cart->add(PouchCart::MAX_LINES + 1, 1));
		$this->assertTrue($cart->add(1, 1), 'existing lines can still grow');
	}

	public function testSetRemoveAndClear(): void{
		$items = array();
		$cart = new PouchCart($items);
		$cart->add(1, 1);
		$cart->add(2, 1);
		$cart->set(1, 4);
		$cart->set(99, 4);
		$this->assertSame(array(1 => 4, 2 => 1), $items, 'set() ignores products not in the cart');
		$cart->set(2, 0);
		$this->assertSame(array(1 => 4), $items);
		$cart->remove(1);
		$this->assertTrue($cart->isEmpty());
		$cart->add(7, 1);
		$cart->clear();
		$this->assertSame(array(), $items);
	}
}
