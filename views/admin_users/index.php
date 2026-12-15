<div class="page-header">
	<h1>Admins</h1>
	<a class="button" href="<?php echo appUrl('/admin/admins/new'); ?>">Add admin</a>
</div>
<ul class="role-list muted">
	<?php foreach(PouchRoles::ROLES as $id => list($label, $description)){ ?><li><strong><?php echo h($label); ?>:</strong> <?php echo h($description); ?></li><?php } ?>
</ul>
<div class="card card-flush">
	<div class="table-wrap">
		<table class="data">
			<thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Last signed in</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
			<tbody>
				<?php foreach($view_data['admins'] as $a){ $is_me = (int)$a['id'] === (int)$application_data['admin']['id']; ?>
					<tr>
						<td><?php echo h($a['name']); ?><?php if($is_me){ ?> <span class="badge">You</span><?php } ?><?php if($a['totp_secret'] !== null){ ?> <span class="badge badge-fulfilled">Uses codes</span><?php } ?></td>
						<td><?php echo h($a['email']); ?></td>
						<td>
							<?php if($is_me){ ?>
								<?php echo h(PouchRoles::label($a['role'])); ?>
							<?php }else{ ?>
								<form class="inline-role" method="post" action="<?php echo appUrl('/admin/admins/role/'.$a['id']); ?>">
									<?php echo csrfField(); ?>
									<label class="visually-hidden" for="role-<?php echo (int)$a['id']; ?>">Role for <?php echo h($a['name']); ?></label>
									<select id="role-<?php echo (int)$a['id']; ?>" name="role" data-autosubmit>
										<?php foreach(PouchRoles::ROLES as $id => list($label)){ ?><option value="<?php echo h($id); ?>"<?php echo $a['role'] === $id ? ' selected' : ''; ?>><?php echo h($label); ?></option><?php } ?>
									</select>
									<noscript><button class="button-link" type="submit">Change</button></noscript>
								</form>
							<?php } ?>
						</td>
						<td class="tabular"><?php echo $a['last_login_at'] ? h(formatDate($a['last_login_at'])) : '<span class="muted">Never</span>'; ?></td>
						<td class="num">
							<?php if($is_me){ ?>
								<a href="<?php echo appUrl('/admin/account'); ?>">Edit your account</a>
							<?php }else{ ?>
								<?php if($a['totp_secret'] !== null){ ?>
									<form method="post" action="<?php echo appUrl('/admin/admins/disable-codes/'.$a['id']); ?>" data-confirm="Turn off sign-in codes for <?php echo h($a['name']); ?>? Only do this if they asked you to: their password alone will sign them in.">
										<?php echo csrfField(); ?>
										<button class="button-link" type="submit">Turn off codes<span class="visually-hidden"> for <?php echo h($a['name']); ?></span></button>
									</form>
								<?php } ?>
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
