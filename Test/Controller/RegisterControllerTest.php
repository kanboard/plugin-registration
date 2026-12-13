<?php

namespace KanboardTests\units;

use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Registration\Controller\Register;
use Kanboard\Plugin\Registration\Plugin;

class RegisterControllerTest extends Base
{
    protected function setUp(): void
    {
        parent::setUp();

        $plugin = new Plugin($this->container);
        foreach ($plugin->getClasses() as $namespace => $classes) {
            foreach ($classes as $name) {
                $class = '\\Kanboard\\'.$namespace.'\\'.$name;
                $this->container[lcfirst($name)] = function ($c) use ($class) {
                    return new $class($c);
                };
            }
        }
    }

    public function testSaveIgnoresFieldsOutsideTheSignUpForm()
    {
        $this->buildRequest('redirect', array(), array(
            'csrf_token' => $this->container['token']->getCSRFToken(),
            'username' => 'eve',
            'name' => 'Eve',
            'email' => 'eve@example.test',
            'password' => 'Passw0rd123',
            'confirmation' => 'Passw0rd123',
            'role' => Role::APP_ADMIN,
            'is_active' => 1,
            'api_access_token' => 'attacker-chosen-token',
        ));

        (new Register($this->container))->save();

        $user = $this->container['userModel']->getByUsername('eve');
        $this->assertNotEmpty($user);
        $this->assertEquals(Role::APP_USER, $user['role']);
        $this->assertEquals(0, $user['is_active']);
        $this->assertEmpty($user['api_access_token']);
        $this->assertEmpty($user['password'], 'The password is chosen on the activation page, not at sign-up');
        $this->assertNotEmpty($this->container['userMetadataModel']->get($user['id'], 'registration_token'));

        $expiration = (int) $this->container['userMetadataModel']->get($user['id'], 'registration_token_expiration');
        $this->assertGreaterThan(time() + Register::TOKEN_LIFETIME - 60, $expiration);
        $this->assertLessThanOrEqual(time() + Register::TOKEN_LIFETIME, $expiration);
    }

    public function testActivateShowsTheFormWithoutActivating()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() + 3600);

        // Mail scanners fetch links: opening the link must not change anything.
        $this->buildRequest('html', array('user_id' => $user_id, 'token' => 'secret'));
        (new Register($this->container))->activate();

        $this->assertUserIsPending($user_id);
    }

    public function testActivateWithWrongToken()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() + 3600);

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => 'wrong'));
        (new Register($this->container))->activate();

        $this->assertUserIsPending($user_id);
    }

    public function testActivateWithEmptyToken()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() + 3600);

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => ''));
        (new Register($this->container))->activate();

        $this->assertUserIsPending($user_id);
    }

    public function testActivateWithExpiredToken()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() - 1);

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => 'secret'));
        (new Register($this->container))->activate();

        $this->assertUserIsPending($user_id);
    }

    public function testActivateWithTokenWithoutExpiration()
    {
        // Registrations made before links expired have no expiration: they count as expired.
        $user_id = $this->createPendingUser('alice', 'secret');

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => 'secret'));
        (new Register($this->container))->activate();

        $this->assertUserIsPending($user_id);
    }

    public function testActivateWithoutPendingRegistration()
    {
        $user_id = $this->createInactiveUser('disabled');

        $this->buildRequest('redirect', array('user_id' => $user_id));
        (new Register($this->container))->activate();

        $this->assertEquals(0, $this->container['userModel']->getById($user_id)['is_active']);
    }

    public function testConfirmSetsThePasswordAndActivates()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() + 3600);

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => 'secret'), array(
            'csrf_token' => $this->container['token']->getCSRFToken(),
            'password' => 'Passw0rd123',
            'confirmation' => 'Passw0rd123',
        ));
        (new Register($this->container))->confirm();

        $user = $this->container['userModel']->getById($user_id);
        $this->assertEquals(1, $user['is_active']);
        $this->assertTrue(password_verify('Passw0rd123', $user['password']));
        $this->assertSame('', $this->container['userMetadataModel']->get($user_id, 'registration_token'));
        $this->assertSame('', $this->container['userMetadataModel']->get($user_id, 'registration_token_expiration'));
    }

    public function testConfirmWithMismatchedPasswords()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() + 3600);

        $this->buildRequest('html', array('user_id' => $user_id, 'token' => 'secret'), array(
            'csrf_token' => $this->container['token']->getCSRFToken(),
            'password' => 'Passw0rd123',
            'confirmation' => 'Other123',
        ));
        (new Register($this->container))->confirm();

        $this->assertUserIsPending($user_id);
    }

    public function testConfirmWithoutCSRFToken()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() + 3600);

        $this->buildRequest('html', array('user_id' => $user_id, 'token' => 'secret'), array(
            'password' => 'Passw0rd123',
            'confirmation' => 'Passw0rd123',
        ));
        (new Register($this->container))->confirm();

        $this->assertUserIsPending($user_id);
    }

    public function testConfirmWithWrongToken()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() + 3600);

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => 'wrong'), array(
            'csrf_token' => $this->container['token']->getCSRFToken(),
            'password' => 'Passw0rd123',
            'confirmation' => 'Passw0rd123',
        ));
        (new Register($this->container))->confirm();

        $this->assertUserIsPending($user_id);
    }

    public function testConfirmWithExpiredToken()
    {
        $user_id = $this->createPendingUser('alice', 'secret', time() - 1);

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => 'secret'), array(
            'csrf_token' => $this->container['token']->getCSRFToken(),
            'password' => 'Passw0rd123',
            'confirmation' => 'Passw0rd123',
        ));
        (new Register($this->container))->confirm();

        $this->assertUserIsPending($user_id);
    }

    public function testConfirmWithoutPendingRegistration()
    {
        $user_id = $this->createInactiveUser('disabled');

        $this->buildRequest('redirect', array('user_id' => $user_id, 'token' => ''), array(
            'csrf_token' => $this->container['token']->getCSRFToken(),
            'password' => 'Passw0rd123',
            'confirmation' => 'Passw0rd123',
        ));
        (new Register($this->container))->confirm();

        $user = $this->container['userModel']->getById($user_id);
        $this->assertEquals(0, $user['is_active']);
        $this->assertEmpty($user['password']);
    }

    private function createInactiveUser($username)
    {
        $user_id = $this->container['userModel']->create(array('username' => $username, 'is_active' => 0));
        $this->assertNotFalse($user_id);

        return $user_id;
    }

    private function createPendingUser($username, $token, $expiration = null)
    {
        $user_id = $this->createInactiveUser($username);
        $metadata = array('registration_token' => $token);

        if ($expiration !== null) {
            $metadata['registration_token_expiration'] = $expiration;
        }

        $this->container['userMetadataModel']->save($user_id, $metadata);

        return $user_id;
    }

    private function assertUserIsPending($user_id)
    {
        $user = $this->container['userModel']->getById($user_id);
        $this->assertEquals(0, $user['is_active']);
        $this->assertEmpty($user['password']);
        $this->assertNotSame('', $this->container['userMetadataModel']->get($user_id, 'registration_token'));
    }

    private function buildRequest($expectedResponse, array $get, array $post = array())
    {
        $this->container['request'] = new Request(
            $this->container,
            array('REQUEST_METHOD' => empty($post) ? 'GET' : 'POST'),
            empty($get) ? array('controller' => 'Register') : $get,
            $post,
            array(),
            array()
        );

        $this->container['response'] = $this->getMockBuilder(Response::class)
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('redirect', 'html'))
            ->getMock();

        $this->container['response']->expects($this->exactly($expectedResponse === 'redirect' ? 1 : 0))->method('redirect');
        $this->container['response']->expects($this->exactly($expectedResponse === 'html' ? 1 : 0))->method('html');
    }
}
