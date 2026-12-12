<div class="page-header">
	<h1>Admins</h1>
	<a class="button" href="<?php echo appUrl('/admin/admins/new'); ?>">Add admin</a>
</div>
<p class="muted">Every admin can manage the whole store: products, orders, settings and other admins.</p>
<div class="card card-flush">
	<div class="table-wrap">
		<table class="data">
			<thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Last signed in</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
			<tbody>
				<?php foreach($view_data['admins'] as $a){ $is_me = (int)$a['id'] === (int)$application_data['admin']['id']; ?>
					<tr>
						<td><?php echo h($a['name']); ?><?php if($is_me){ ?> <span class="badge">You</span><?php } ?></td>
						<td><?php echo h($a['email']); ?></td>
						<td class="tabular"><?php echo $a['last_login_at'] ? h(formatDate($a['last_login_at'])) : '<span class="muted">Never</span>'; ?></td>
						<td class="num">
							<?php if($is_me){ ?>
								<a href="<?php echo appUrl('/admin/account'); ?>">Edit your account</a>
							<?php }else{ ?>
								<form method="post" action="<?php echo appUrl('/admin/admins/delete/'.$a['id']); ?>" data-confirm="Remove <?php echo h($a['name']); ?>? They won't be able to sign in any more.">
									<?php echo csrfField(); ?>
									<button class="button-link danger" type="submit">Remove<span class="visually-hidden"> <?php echo h($a['name']); ?></span></button>
								</form>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
</div>
