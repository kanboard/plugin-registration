<?php

namespace Kanboard\Plugin\Registration\Model;

use Kanboard\Core\Base;
use Kanboard\Model\UserModel;
use Kanboard\Plugin\Registration\Controller\Register;

/**
 * Registration Model
 *
 * Limits how often the sign-up form sends email.
 *
 * @package  model
 */
class RegistrationModel extends Base
{
    /**
     * Table holding the registration token and IP address of pending sign-ups
     *
     * @var string
     */
    const METADATA_TABLE = 'user_has_metadata';

    /**
     * Normalize an email address to compare recipients
     *
     * Case and "+tag" suffixes are ignored: they reach the same mailbox.
     *
     * @static
     * @access public
     * @param  string $email
     * @return string
     */
    public static function normalizeEmail($email)
    {
        $email = strtolower(trim((string) $email));
        $position = strrpos($email, '@');

        if ($position === false) {
            return $email;
        }

        $local = substr($email, 0, $position);
        $domain = substr($email, $position + 1);
        $plus = strpos($local, '+');

        if ($plus !== false) {
            $local = substr($local, 0, $plus);
        }

        return $local.'@'.$domain;
    }

    /**
     * Check if a sign-up with this email address is waiting for activation
     *
     * @access public
     * @param  string $email
     * @return bool
     */
    public function hasPendingRegistration($email)
    {
        $email = self::normalizeEmail($email);

        $emails = $this->db->table(UserModel::TABLE)
            ->join(self::METADATA_TABLE, 'user_id', 'id')
            ->eq(self::METADATA_TABLE.'.name', 'registration_token')
            ->eq(UserModel::TABLE.'.is_active', 0)
            ->gt(self::METADATA_TABLE.'.changed_on', time() - Register::TOKEN_LIFETIME)
            ->findAllByColumn(UserModel::TABLE.'.email');

        // Compared here rather than in SQL: no LIKE wildcards, no collation differences between databases.
        foreach ($emails as $pendingEmail) {
            if (self::normalizeEmail($pendingEmail) === $email) {
                return true;
            }
        }

        return false;
    }

    /**
     * Count the sign-ups made from an IP address during the last window
     *
     * @access public
     * @param  string $ip
     * @return integer
     */
    public function countRecentRegistrations($ip)
    {
        return $this->db->table(self::METADATA_TABLE)
            ->eq('name', 'registration_ip')
            ->eq('value', (string) $ip)
            ->gte('changed_on', time() - REGISTRATION_SIGNUP_WINDOW)
            ->count();
    }
}
