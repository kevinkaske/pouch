<?php
class AdminCategoriesController extends AdminController{
	public $post_only_actions = array('create', 'update', 'delete');

	//GET /admin/categories
	function index(){
		$this->values['categories'] = $this->db->rawQuery(
			'SELECT c.*, COUNT(p.id) AS product_count FROM categories c LEFT JOIN products p ON p.category_id = c.id GROUP BY c.id ORDER BY c.position ASC, c.name ASC'
		);
		$this->title('Categories');
	}

	//GET /admin/categories/new
	function new(){
		$this->form(array('id' => null, 'name' => '', 'slug' => '', 'description' => '', 'position' => 0), array(), 'New category');
	}

	//POST /admin/categories/create
	function create(){
		list($category, $errors) = PouchCatalog::validateCategory($this->db, $_POST);
		if(count($errors) === 0){
			$now = date('Y-m-d H:i:s');
			$this->db->insert('categories', array_merge($category, array('created_at' => $now, 'updated_at' => $now)));
			flash('notice', $category['name'].' was created.');
			$this->redirect('/admin/categories');
		}
		$this->form(array_merge($category, array('id' => null, 'position' => $_POST['position'] ?? '')), $errors, 'New category');
	}

	//GET /admin/categories/edit/{id}
	function edit(){
		$category = $this->findOr404('categories');
		$this->form($category, array(), $category['name']);
	}

	//POST /admin/categories/update/{id}
	function update(){
		$existing = $this->findOr404('categories');
		list($category, $errors) = PouchCatalog::validateCategory($this->db, $_POST, $existing['id']);
		if(count($errors) === 0){
			$category['updated_at'] = date('Y-m-d H:i:s');
			$this->db->where('id', $existing['id']);
			$this->db->update('categories', $category);
			flash('notice', $category['name'].' was saved.');
			$this->redirect('/admin/categories');
		}
		$this->form(array_merge($existing, $category, array('position' => $_POST['position'] ?? '')), $errors, $existing['name']);
	}

	//POST /admin/categories/delete/{id}. Its products stay, without a category.
	function delete(){
		$category = $this->findOr404('categories');
		$this->db->where('id', $category['id']);
		$this->db->delete('categories');
		flash('notice', $category['name'].' was deleted. Its products are kept without a category.');
		$this->redirect('/admin/categories');
	}

	private function form(array $category, array $errors, $title){
		$this->values['category'] = $category;
		$this->values['errors'] = $errors;
		$this->title($title);
	}
}
?>
