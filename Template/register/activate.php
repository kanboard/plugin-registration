<div class="form-login">
    <div class="page-header">
        <h2><?= t('Activate your account') ?></h2>
    </div>
    <p><?= t('Choose a password for the account %s.', $user['username']) ?></p>
    <form method="post" action="<?= $this->url->href('Register', 'confirm', array('plugin' => 'Registration', 'user_id' => $user_id, 'token' => $token)) ?>">

        <?= $this->form->csrf() ?>

        <?= $this->form->label(t('Password'), 'password') ?>
        <?= $this->form->password('password', $values, $errors, array('required', 'autofocus', 'autocomplete="new-password"')) ?>

        <?= $this->form->label(t('Confirmation'), 'confirmation') ?>
        <?= $this->form->password('confirmation', $values, $errors, array('required', 'autocomplete="new-password"')) ?>

        <div class="form-actions">
            <button type="submit" class="btn btn-blue"><?= t('Activate my account') ?></button>
        </div>
    </form>
</div>
