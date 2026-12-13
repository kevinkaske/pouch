<?php
//Product reviews from customers: approve them to show on the product page,
//reject them, reply in public, or delete them.
class AdminReviewsController extends AdminController{
	public $post_only_actions = array('moderate', 'reply', 'delete');

	//GET /admin/reviews, with optional ?status= (waiting by default)
	function index(){
		$status = PouchText::input($this->query_string['status'] ?? 'pending');
		if($status !== 'all' && !isset(PouchReviews::STATUSES[$status])){
			$status = 'pending';
		}
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		list($this->values['reviews'], $this->values['total_pages']) = PouchReviews::forAdmin($this->db, $status, $page);
		$this->values['status'] = $status;
		$this->values['page'] = $page;
		$this->title('Reviews');
	}

	//POST /admin/reviews/moderate/{id} with status (approved or rejected)
	function moderate(){
		$review = $this->findReview();
		$status = PouchText::input($_POST['status'] ?? '');
		if(PouchReviews::moderate($this->db, $review, $status)){
			flash('notice', $status === 'approved' ? 'The review is on the product page.' : 'The review was rejected, so it isn\'t shown.');
		}
		$this->back();
	}

	//POST /admin/reviews/reply/{id} with reply (empty removes it)
	function reply(){
		$review = $this->findReview();
		$error = PouchReviews::reply($this->db, $review, $_POST['reply'] ?? '');
		if($error !== null){
			flash('error', $error);
		}else{
			flash('notice', trim((string)($_POST['reply'] ?? '')) !== '' ? 'Your reply was saved.'.($review['status'] === 'approved' ? ' It shows under the review.' : ' It shows under the review once you approve it.') : 'Your reply was removed.');
		}
		$this->back();
	}

	//POST /admin/reviews/delete/{id}
	function delete(){
		PouchReviews::delete($this->db, $this->findReview());
		flash('notice', 'The review was deleted.');
		$this->back();
	}

	private function findReview(){
		$review = PouchReviews::find($this->db, (int)$this->id);
		if($review === null){
			$this->notFound();
		}
		return $review;
	}

	//Back to the list the admin was on
	private function back(){
		$status = PouchText::input($_POST['return_status'] ?? 'pending');
		$this->redirect('/admin/reviews'.($status !== 'pending' && ($status === 'all' || isset(PouchReviews::STATUSES[$status])) ? '?status='.urlencode($status) : ''));
	}
}
?>
