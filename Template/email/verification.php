<p><?= t('Hello %s', ! empty($user['name']) ? $user['name'] : $user['username']) ?>,</p>
<p><?= t('Someone signed up on Kanboard with the username %s and this email address.', $user['username']) ?></p>
<p>
    <?= t('Click on this link to choose your password and activate your account:') ?>
    <a href="<?= $this->url->href('Register', 'activate', array('plugin' => 'Registration', 'token' => $token, 'user_id' => $user['id']), false, '', true) ?>"><?= t('activate my account') ?></a>
</p>
<p><?= t('This link expires in 48 hours.') ?></p>
<p><?= t('If you did not sign up, ignore this email: no account will be activated.') ?></p>
