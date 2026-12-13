<?php

namespace KanboardTests\units;

use Kanboard\Plugin\Registration\Controller\Register;
use Kanboard\Plugin\Registration\Model\RegistrationModel;
use Kanboard\Plugin\Registration\Plugin;

class RegistrationModelTest extends Base
{
    protected function setUp(): void
    {
        parent::setUp();

        // Plugin.php defines the default limits.
        new Plugin($this->container);
    }

    public function testNormalizeEmail()
    {
        $this->assertSame('bob@example.org', RegistrationModel::normalizeEmail('bob@example.org'));
        $this->assertSame('bob@example.org', RegistrationModel::normalizeEmail(' Bob@Example.ORG '));
        $this->assertSame('bob@example.org', RegistrationModel::normalizeEmail('bob+tag@example.org'));
        $this->assertSame('bob@example.org', RegistrationModel::normalizeEmail('Bob+a+b@example.org'));
        $this->assertSame('b.o_b@example.org', RegistrationModel::normalizeEmail('b.o_b@example.org'));
    }

    public function testHasPendingRegistration()
    {
        $model = new RegistrationModel($this->container);
        $this->createPendingUser('bob', 'bob@example.org');

        $this->assertTrue($model->hasPendingRegistration('bob@example.org'));
        $this->assertTrue($model->hasPendingRegistration('BOB@example.org'));
        $this->assertTrue($model->hasPendingRegistration('bob+other@Example.org'));
        $this->assertFalse($model->hasPendingRegistration('alice@example.org'));
        $this->assertFalse($model->hasPendingRegistration('bob@example.net'));
    }

    public function testHasPendingRegistrationIgnoresSqlWildcards()
    {
        $model = new RegistrationModel($this->container);
        $this->createPendingUser('bob', 'bob_x@example.org');

        $this->assertTrue($model->hasPendingRegistration('bob_x@example.org'));
        $this->assertFalse($model->hasPendingRegistration('bobax@example.org'));
    }

    public function testActivatedRegistrationIsNotPending()
    {
        $model = new RegistrationModel($this->container);
        $user_id = $this->createPendingUser('bob', 'bob@example.org');

        $this->container['userMetadataModel']->remove($user_id, 'registration_token');
        $this->container['userModel']->update(array('id' => $user_id, 'is_active' => 1));

        $this->assertFalse($model->hasPendingRegistration('bob@example.org'));
    }

    public function testExpiredRegistrationIsNotPending()
    {
        $model = new RegistrationModel($this->container);
        $user_id = $this->createPendingUser('bob', 'bob@example.org');

        $this->setMetadataTimestamp($user_id, time() - Register::TOKEN_LIFETIME - 1);

        $this->assertFalse($model->hasPendingRegistration('bob@example.org'));
    }

    public function testAccountWithoutRegistrationIsNotPending()
    {
        $model = new RegistrationModel($this->container);
        $this->container['userModel']->create(array('username' => 'bob', 'email' => 'bob@example.org', 'is_active' => 0));

        $this->assertFalse($model->hasPendingRegistration('bob@example.org'));
    }

    public function testCountRecentRegistrations()
    {
        $model = new RegistrationModel($this->container);
        $this->createPendingUser('user1', 'user1@example.org', '203.0.113.1');
        $this->createPendingUser('user2', 'user2@example.org', '203.0.113.1');
        $this->createPendingUser('user3', 'user3@example.org', '203.0.113.2');
        $old = $this->createPendingUser('user4', 'user4@example.org', '203.0.113.1');

        $this->setMetadataTimestamp($old, time() - REGISTRATION_SIGNUP_WINDOW - 1);

        $this->assertSame(2, $model->countRecentRegistrations('203.0.113.1'));
        $this->assertSame(1, $model->countRecentRegistrations('203.0.113.2'));
        $this->assertSame(0, $model->countRecentRegistrations('203.0.113.3'));
    }

    private function createPendingUser($username, $email, $ip = '203.0.113.1')
    {
        $user_id = $this->container['userModel']->create(array('username' => $username, 'email' => $email, 'is_active' => 0));
        $this->assertNotFalse($user_id);

        $this->container['userMetadataModel']->save($user_id, array(
            'registration_token' => 'token-'.$username,
            'registration_token_expiration' => time() + Register::TOKEN_LIFETIME,
            'registration_ip' => $ip,
        ));

        return $user_id;
    }

    private function setMetadataTimestamp($user_id, $timestamp)
    {
        $this->container['db']->table(RegistrationModel::METADATA_TABLE)
            ->eq('user_id', $user_id)
            ->update(array('changed_on' => $timestamp));
    }
}
