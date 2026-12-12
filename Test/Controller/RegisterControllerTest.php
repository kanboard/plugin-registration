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
        $this->buildRequest(array(), array(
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
        $this->assertNotEmpty($this->container['userMetadataModel']->get($user['id'], 'registration_token'));
    }

    public function testActivateWithValidToken()
    {
        $user_id = $this->createInactiveUser('alice');
        $this->container['userMetadataModel']->save($user_id, array('registration_token' => 'secret'));

        $this->buildRequest(array('user_id' => $user_id, 'token' => 'secret'));
        (new Register($this->container))->activate();

        $user = $this->container['userModel']->getById($user_id);
        $this->assertEquals(1, $user['is_active']);
        $this->assertSame('', $this->container['userMetadataModel']->get($user_id, 'registration_token'));
    }

    public function testActivateWithWrongToken()
    {
        $user_id = $this->createInactiveUser('alice');
        $this->container['userMetadataModel']->save($user_id, array('registration_token' => 'secret'));

        $this->buildRequest(array('user_id' => $user_id, 'token' => 'wrong'));
        (new Register($this->container))->activate();

        $user = $this->container['userModel']->getById($user_id);
        $this->assertEquals(0, $user['is_active']);
    }

    public function testActivateWithoutPendingRegistrationDoesNotEnableUser()
    {
        $user_id = $this->createInactiveUser('disabled');

        $this->buildRequest(array('user_id' => $user_id));
        (new Register($this->container))->activate();

        $user = $this->container['userModel']->getById($user_id);
        $this->assertEquals(0, $user['is_active']);
    }

    public function testActivateWithEmptyTokenDoesNotEnableUser()
    {
        $user_id = $this->createInactiveUser('disabled');

        $this->buildRequest(array('user_id' => $user_id, 'token' => ''));
        (new Register($this->container))->activate();

        $user = $this->container['userModel']->getById($user_id);
        $this->assertEquals(0, $user['is_active']);
    }

    private function createInactiveUser($username)
    {
        $user_id = $this->container['userModel']->create(array('username' => $username, 'is_active' => 0));
        $this->assertNotFalse($user_id);

        return $user_id;
    }

    private function buildRequest(array $get, array $post = array())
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

        $this->container['response']->expects($this->once())->method('redirect');
        $this->container['response']->expects($this->never())->method('html');
    }
}
