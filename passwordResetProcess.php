<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program. If not, see <http://www.gnu.org/licenses/>.
*/

use Gibbon\Http\Url;
use Gibbon\Data\Validator;
use Gibbon\Services\Format;
use Gibbon\Data\PasswordPolicy;
use Gibbon\Contracts\Comms\Mailer;
use Gibbon\Domain\System\LogGateway;
use Gibbon\Domain\User\PersonResetGateway;
use Gibbon\Domain\User\RoleGateway;
use Gibbon\Domain\User\UserGateway;

require_once __DIR__ . '/gibbon.php';

// Sanitize the $_GET and $_POST arrays
$validator = $container->get(Validator::class);
$_GET = $validator->sanitize($_GET);
$_POST = $validator->sanitize($_POST);

$step = $_GET['step'] ?? '';
$URL = Url::fromRoute('passwordReset');

if (count($_POST) <= 1) {
    header("Location: {$URL->withReturn('error0')}");
    exit;
}

// Only accept plain strings from the request, anything else is treated as blank
$input = $step == 1 ? ($_POST['email'] ?? '') : ($_GET['input'] ?? '');
$input = is_string($input) ? trim($input) : '';
$input = $step == 1 ? filter_var($input, FILTER_SANITIZE_EMAIL) : $input;

$URL = $URL->withQueryParam('email', $input);

if ($input == '' or ($step != 1 and $step != 2)) {
    header("Location: {$URL->withReturn('error0')}");
    exit;
}

$userGateway = $container->get(UserGateway::class);
$roleGateway = $container->get(RoleGateway::class);
$resetGateway = $container->get(PersonResetGateway::class);
$logGateway = $container->get(LogGateway::class);

if ($step == 1) { //This is the request phase
    // Respond with the same message whether or not the account exists, and before doing any
    // work, so the response and the time it takes cannot be used to find valid accounts.
    // The request is then processed after the browser has been redirected.
    header("Location: {$URL->withReturn('success0')}");
    header('Connection: close');
    header('Content-Length: 0');

    session_write_close();
    ignore_user_abort(true);
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    try {
        $matches = $userGateway->selectLoginDetailsByUsername($input)->fetchAll();
    } catch (PDOException $e) {
        exit;
    }

    // Only send an email to a single, active account that is allowed to log in
    if (count($matches) != 1) {
        exit;
    }

    $person = $matches[0];

    if (empty($person['email']) || ($person['canLogin'] ?? '') != 'Y') {
        exit;
    }

    if (!empty($person['canLoginRole']) && $person['canLoginRole'] != 'Y') {
        exit;
    }

    $gibbonPersonID = $person['gibbonPersonID'];
    $email = $person['email'];
    $username = $person['username'];
    $preferredName = $person['preferredName'];
    $surname = $person['surname'];

    // Limit repeat requests for the same account
    if ($resetGateway->hasRecentResetByPerson($gibbonPersonID, 5)) {
        exit;
    }

    // Limit the number of emails sent from the same address
    $recentEmails = $logGateway->countRecentByIPAndTitle($_SERVER['REMOTE_ADDR'] ?? '', [
        'User - Forgot Password Request Initiated',
        'User - Forgot Password Request Email Failed',
    ], 60);

    if ($recentEmails >= 100) {
        exit;
    }

    // Generate key
    $key = bin2hex(random_bytes(20));

    // Replace any other requests for this user, and insert the new key
    try {
        $resetGateway->deleteWhere(['gibbonPersonID' => $gibbonPersonID]);
        $gibbonPersonResetID = str_pad($resetGateway->insert(['gibbonPersonID' => $gibbonPersonID, 'key' => $key]), 12, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        exit;
    }

    // Send email
    $subject = $session->get('organisationNameShort').' '.__('Gibbon Password Reset');
    $body = sprintf(__('A password reset request has been initiated for account %1$s, which is registered to this email address.%2$sIf you did not initiate this request, please ignore this email.%2$sIf you do wish to reset your password, please use the link below to access the reset form:%2$s%3$s%2$s%4$s'), $username, "\n\n", '', '');

    $mail = $container->get(Mailer::class);
    $mail->AddAddress($email);
    if ($session->exists('organisationEmail') && $session->get('organisationEmail') != '') {
        $mail->SetFrom($session->get('organisationEmail'), $session->get('organisationName'));
    } else {
        $mail->SetFrom($session->get('organisationAdministratorEmail'), $session->get('organisationName'));
    }
    $mail->Subject = $subject;
    $mail->renderBody('mail/email.twig.html', [
        'title'  => __('Password Reset'),
        'body'   => nl2br(trim($body, "\n")),
        'button' => [
            'url'  => Url::fromRoute('passwordReset')->withAbsoluteUrl()->withQueryParams([
                'input' => $input,
                'step' => 2,
                'gibbonPersonResetID' => $gibbonPersonResetID,
                'key' => $key,
            ]),
            'external' => true,
            'text' => __('Click Here'),
        ],
    ]);

    $details = [
        'gibbonPersonID' => $gibbonPersonID,
        'name' => Format::name('', $preferredName, $surname, 'Staff', false, true),
        'IPAddress' => $_SERVER['REMOTE_ADDR'],
    ];

    try {
        $sent = $mail->Send();
    } catch (Throwable $e) {
        $sent = false;
    }

    if ($sent) {
        // Log this password reset request
        $logGateway->addLog($session->get('gibbonSchoolYearID'), 'User Admin', null, 'User - Forgot Password Request Initiated', $details, $_SERVER['REMOTE_ADDR']);
        exit;
    }

    // The user has already been told to check their email, so record the failure in the log and remove the unused key
    $logGateway->addLog($session->get('gibbonSchoolYearID'), 'User Admin', null, 'User - Forgot Password Request Email Failed', $details, $_SERVER['REMOTE_ADDR']);
    $resetGateway->deleteWhere(['gibbonPersonID' => $gibbonPersonID]);
    exit;
}

// This is the confirmation/reset phase
$key = $_GET['key'] ?? '';
$gibbonPersonResetID = $_GET['gibbonPersonResetID'] ?? '';

// Verify authenticity of this request and check it is fresh (within 48 hours)
$reset = $resetGateway->getValidReset($gibbonPersonResetID, $key);

if (empty($reset)) {
    header("Location: {$URL->withReturn('error2')}");
    exit;
}

// Errors with the new password return to the reset form, so the same link can be used again
$URLForm = Url::fromRoute('passwordReset')->withQueryParams([
    'input' => $input,
    'step' => 2,
    'gibbonPersonResetID' => $gibbonPersonResetID,
    'key' => $key,
]);

$gibbonPersonID = $reset['gibbonPersonID'];
$person = $userGateway->getByID($gibbonPersonID, ['gibbonPersonID', 'preferredName', 'surname', 'canLogin', 'gibbonRoleIDPrimary', 'status', 'passwordStrong', 'passwordStrongSalt']);

if (empty($person) || ($person['status'] ?? '') != 'Full') {
    header("Location: {$URL->withReturn('error4')}");
    exit;
}

if (($person['canLogin'] ?? '') != 'Y') {
    header("Location: {$URL->withReturn('fail2')}");
    exit;
}

$role = !empty($person['gibbonRoleIDPrimary']) ? $roleGateway->getRoleByID($person['gibbonRoleIDPrimary']) : [];

if (!empty($role['canLoginRole']) && $role['canLoginRole'] != 'Y') {
    header("Location: {$URL->withReturn('fail9')}");
    exit;
}

$passwordNew = $_POST['passwordNew'] ?? '';
$passwordConfirm = $_POST['passwordConfirm'] ?? '';
$passwordNew = is_string($passwordNew) ? $passwordNew : '';
$passwordConfirm = is_string($passwordConfirm) ? $passwordConfirm : '';

// Check passwords are not blank
if ($passwordNew == '' or $passwordConfirm == '') {
    header("Location: {$URLForm->withReturn('error1')}");
    exit;
}

// Check that new password is not same as old password
if (hash_equals((string) ($person['passwordStrong'] ?? ''), hash('sha256', ($person['passwordStrongSalt'] ?? '').$passwordNew))) {
    header("Location: {$URLForm->withReturn('error7')}");
    exit;
}

// Check strength of password
/** @var PasswordPolicy */
$passwordPolicies = $container->get(PasswordPolicy::class);
if (!$passwordPolicies->validate($passwordNew)) {
    header("Location: {$URLForm->withReturn('error6')}");
    exit;
}

// Check new passwords match
if ($passwordNew != $passwordConfirm) {
    header("Location: {$URLForm->withReturn('error5')}");
    exit;
}

// Update password
$salt = getSalt();
$passwordStrong = hash('sha256', $salt.$passwordNew);

try {
    $userGateway->update($gibbonPersonID, [
        'passwordStrong' => $passwordStrong,
        'passwordStrongSalt' => $salt,
        'passwordForceReset' => 'N',
        'failCount' => 0,
    ]);
    $session->forget('loginWaitUntil');
} catch (PDOException $e) {
    header("Location: {$URLForm->withReturn('error2')}");
    exit;
}

// Remove requests for this person
$resetGateway->deleteWhere(['gibbonPersonID' => $gibbonPersonID]);

// Log this password change
$details = [
    'gibbonPersonID' => $gibbonPersonID,
    'name' => Format::name('', $person['preferredName'], $person['surname'], 'Staff', false, true),
    'IPAddress' => $_SERVER['REMOTE_ADDR'],
];
$logGateway->addLog($session->get('gibbonSchoolYearID'), 'User Admin', null, 'User - Password Changed Through Forgot Password', $details, $_SERVER['REMOTE_ADDR']);

// Return
header("Location: {$URL->withReturn('success1')}");
exit;
