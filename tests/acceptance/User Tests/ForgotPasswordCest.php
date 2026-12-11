<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
*/

/**
 * Tests the forgot password flow: requesting a reset link, and using the link to set a new password.
 *
 * Email is not sent or read by these tests. Reset links are created by inserting a request directly
 * into the database, using the same hashed key format as the application.
 *
 * Step 1 finishes its work after the browser has been redirected, so tests that check the database
 * after a request wait a moment first.
 *
 * Uses testingparent (no email address) and testingstudent (has an email address).
 */
class ForgotPasswordCest
{
    protected const KEY = '0123456789abcdef0123456789abcdef01234567';
    protected const NEW_PASSWORD = 'UnFZLTtJ9!';

    // Values from tests/_data/dump.sql
    protected const PARENT_USERNAME = 'testingparent';
    protected const PARENT_PASSWORD = 'UVSf5t7epNa7';
    protected const PARENT_HASH = '5562ca7b5775ed5678c3523035ec347da2b7e26b0f5bb5ad1d4ac6a9af0274d6';
    protected const PARENT_SALT = '/bceFHiIKmnOQRstVwxXZ2';

    protected const STUDENT_USERNAME = 'testingstudent';

    public function _before(AcceptanceTester $I)
    {
        $this->cleanUp($I);
    }

    public function _after(AcceptanceTester $I)
    {
        $this->cleanUp($I);
    }

    // REQUESTING A LINK ------------------------------------------------------------------------

    public function requestForUnknownAccountShowsTheSameMessage(AcceptanceTester $I)
    {
        $I->wantTo('see the same message when requesting a reset for an account that does not exist');

        $before = $I->grabNumRecords('gibbonPersonReset');

        $this->requestReset($I, 'no-such-account-exists');

        $I->seeSuccessMessage('Password reset request successfully initiated, please check your email.');
        $I->dontSee('non-existent');

        $this->waitForBackgroundProcessing();
        $I->assertSame($before, $I->grabNumRecords('gibbonPersonReset'), 'No reset request should be created');
    }

    public function requestForAccountWithoutEmailShowsTheSameMessage(AcceptanceTester $I)
    {
        $I->wantTo('see the same message when requesting a reset for an account with no email address');

        $this->requestReset($I, self::PARENT_USERNAME);

        $I->seeSuccessMessage('Password reset request successfully initiated, please check your email.');

        $this->waitForBackgroundProcessing();
        $I->dontSeeInDatabase('gibbonPersonReset', ['gibbonPersonID' => $this->personID($I, self::PARENT_USERNAME)]);
    }

    public function requestWithBlankUsernameShowsError(AcceptanceTester $I)
    {
        $I->wantTo('see an error when requesting a reset without a username');

        $this->requestReset($I, '');

        $I->seeErrorMessage('Email address not set.');
    }

    public function repeatRequestWithinFiveMinutesDoesNotReplaceTheLink(AcceptanceTester $I)
    {
        $I->wantTo('see the existing link kept when a reset is requested again straight away');

        $personID = $this->personID($I, self::STUDENT_USERNAME);
        $resetID = $this->seedReset($I, self::STUDENT_USERNAME, self::KEY);

        $this->requestReset($I, self::STUDENT_USERNAME);

        $I->seeSuccessMessage('Password reset request successfully initiated, please check your email.');

        $this->waitForBackgroundProcessing();
        $I->seeInDatabase('gibbonPersonReset', ['gibbonPersonResetID' => $resetID, 'key' => hash('sha256', self::KEY)]);
        $I->seeNumRecords(1, 'gibbonPersonReset', ['gibbonPersonID' => $personID]);
    }

    public function processScriptRejectsRequestsWithoutFormData(AcceptanceTester $I)
    {
        $I->wantTo('see an error when the reset script is opened directly');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);

        $I->amOnPage('/passwordResetProcess.php?step=2&input='.self::PARENT_USERNAME.'&gibbonPersonResetID='.$resetID.'&key='.self::KEY);

        $I->seeErrorMessage('This page requires you to be logged in to access it. Please login and try again.');
        $I->seeInDatabase('gibbonPersonReset', ['gibbonPersonResetID' => $resetID]);
    }

    // USING A LINK -----------------------------------------------------------------------------

    public function validLinkShowsTheResetForm(AcceptanceTester $I)
    {
        $I->wantTo('see the reset form when I open a valid link');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);

        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $I->see('Your reset request is valid: you may proceed.');
        $I->seeElement('input[name=passwordNew]');
        $I->seeElement('input[name=passwordConfirm]');
    }

    public function linkIsStillValidJustUnderTwoDaysOld(AcceptanceTester $I)
    {
        $I->wantTo('see the reset form when the link is 47 hours old');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY, '47 HOUR');

        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $I->see('Your reset request is valid: you may proceed.');
        $I->seeElement('input[name=passwordNew]');
    }

    public function linkOlderThanTwoDaysIsRejected(AcceptanceTester $I)
    {
        $I->wantTo('see an error when the link is more than 48 hours old');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY, '49 HOUR');

        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $this->seeInvalidLink($I);
    }

    public function linkWithWrongKeyIsRejected(AcceptanceTester $I)
    {
        $I->wantTo('see an error when the key in the link is wrong');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);

        $I->amOnPage($this->linkTo($resetID, 'ffffffffffffffffffffffffffffffffffffffff'));

        $this->seeInvalidLink($I);
    }

    public function linkWithUnknownIDIsRejected(AcceptanceTester $I)
    {
        $I->wantTo('see an error when the reset ID in the link does not exist');

        $this->seedReset($I, self::PARENT_USERNAME, self::KEY);

        $I->amOnPage($this->linkTo('000099999999', self::KEY));

        $this->seeInvalidLink($I);
    }

    public function linkWithArrayKeyIsRejected(AcceptanceTester $I)
    {
        $I->wantTo('see an error, not a crash, when the key in the link is an array');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);

        $I->amOnPage('/index.php?q=/passwordReset.php&step=2&input='.self::PARENT_USERNAME.'&gibbonPersonResetID='.$resetID.'&key[]='.self::KEY);

        $this->seeInvalidLink($I);
    }

    public function storedHashCannotBeUsedAsTheKey(AcceptanceTester $I)
    {
        $I->wantTo('see an error when the link uses the hash stored in the database as its key');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);

        $I->amOnPage($this->linkTo($resetID, hash('sha256', self::KEY)));

        $this->seeInvalidLink($I);
    }

    public function unhashedKeyInTheDatabaseIsRejected(AcceptanceTester $I)
    {
        $I->wantTo('see an error when a request has a key that was stored without being hashed');

        $personID = $this->personID($I, self::PARENT_USERNAME);
        $I->executeOnDatabase("INSERT INTO gibbonPersonReset (gibbonPersonID, `key`, timestamp) VALUES ($personID, '".self::KEY."', NOW())");
        $resetID = $this->resetID($I, $personID);

        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $this->seeInvalidLink($I);
    }

    // SETTING A NEW PASSWORD -------------------------------------------------------------------

    public function mismatchedPasswordsReturnToTheFormWithAMessage(AcceptanceTester $I)
    {
        $I->wantTo('stay on the reset form when the two passwords do not match');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);
        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $this->submitNewPassword($I, self::NEW_PASSWORD, 'Different1!Password');

        $I->seeErrorMessage('Your request failed due to non-matching passwords.');
        $I->seeElement('input[name=passwordNew]');
        $I->seeInDatabase('gibbonPersonReset', ['gibbonPersonResetID' => $resetID]);
        $I->seeInDatabase('gibbonPerson', ['username' => self::PARENT_USERNAME, 'passwordStrong' => self::PARENT_HASH]);
    }

    public function weakPasswordReturnsToTheFormWithAMessage(AcceptanceTester $I)
    {
        $I->wantTo('stay on the reset form when the new password is too weak');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);
        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $this->submitNewPassword($I, 'a', 'a');

        $I->seeErrorMessage('does not meet the minimum requirements for strength');
        $I->seeElement('input[name=passwordNew]');
        $I->seeInDatabase('gibbonPersonReset', ['gibbonPersonResetID' => $resetID]);
    }

    public function currentPasswordIsRejected(AcceptanceTester $I)
    {
        $I->wantTo('see an error when the new password is the same as the current password');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);
        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $this->submitNewPassword($I, self::PARENT_PASSWORD, self::PARENT_PASSWORD);

        $I->seeErrorMessage('your new password is the same as your current password');
        $I->seeElement('input[name=passwordNew]');
        $I->seeInDatabase('gibbonPerson', ['username' => self::PARENT_USERNAME, 'passwordStrong' => self::PARENT_HASH]);
    }

    public function blankPasswordsReturnToTheFormWithAMessage(AcceptanceTester $I)
    {
        $I->wantTo('stay on the reset form when the passwords are left blank');

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);
        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $this->submitNewPassword($I, '', '');

        $I->seeErrorMessage('Your request failed because your inputs were invalid.');
        $I->seeElement('input[name=passwordNew]');
        $I->seeInDatabase('gibbonPersonReset', ['gibbonPersonResetID' => $resetID]);
    }

    public function validLinkSetsTheNewPasswordOnlyOnce(AcceptanceTester $I)
    {
        $I->wantTo('reset my password using the link, and not be able to use the link again');

        $personID = $this->personID($I, self::PARENT_USERNAME);
        $I->updateFromDatabase('gibbonPerson', ['failCount' => 2], ['username' => self::PARENT_USERNAME]);

        $resetID = $this->seedReset($I, self::PARENT_USERNAME, self::KEY);
        $I->amOnPage($this->linkTo($resetID, self::KEY));

        $this->submitNewPassword($I, self::NEW_PASSWORD, self::NEW_PASSWORD);

        $I->seeSuccessMessage('Password reset was successful: you may now log in.');
        $I->dontSeeInDatabase('gibbonPersonReset', ['gibbonPersonID' => $personID]);
        $I->dontSeeInDatabase('gibbonPerson', ['username' => self::PARENT_USERNAME, 'passwordStrong' => self::PARENT_HASH]);
        $I->seeInDatabase('gibbonPerson', ['username' => self::PARENT_USERNAME, 'failCount' => 0]);
        $I->seeInDatabase('gibbonLog', ['title' => 'User - Password Changed Through Forgot Password', 'serialisedArray LIKE' => '%'.$personID.'%']);

        // The link cannot be used again
        $I->amOnPage($this->linkTo($resetID, self::KEY));
        $this->seeInvalidLink($I);

        // The new password works
        $I->login(self::PARENT_USERNAME, self::NEW_PASSWORD);
    }

    // HELPERS ----------------------------------------------------------------------------------

    protected function requestReset(AcceptanceTester $I, string $username): void
    {
        $I->amOnPage('/index.php?q=/passwordReset.php');
        $I->submitForm('form[id=action]', ['email' => $username]);
    }

    protected function submitNewPassword(AcceptanceTester $I, string $password, string $confirm): void
    {
        $I->submitForm('form[id=action]', ['passwordNew' => $password, 'passwordConfirm' => $confirm]);
    }

    protected function linkTo(string $resetID, string $key): string
    {
        return '/index.php?q=/passwordReset.php&step=2&input='.self::PARENT_USERNAME.'&gibbonPersonResetID='.$resetID.'&key='.$key;
    }

    protected function seeInvalidLink(AcceptanceTester $I): void
    {
        $I->see('Your reset request is invalid: you may not proceed.');
        $I->dontSeeElement('input[name=passwordNew]');
    }

    protected function waitForBackgroundProcessing(): void
    {
        sleep(1);
    }

    protected function personID(AcceptanceTester $I, string $username): string
    {
        return (string) $I->grabFromDatabase('gibbonPerson', 'gibbonPersonID', ['username' => $username]);
    }

    protected function resetID(AcceptanceTester $I, string $personID): string
    {
        return str_pad((string) $I->grabFromDatabase('gibbonPersonReset', 'gibbonPersonResetID', ['gibbonPersonID' => $personID]), 12, '0', STR_PAD_LEFT);
    }

    /**
     * Inserts a reset request in the format used by the application: only the hash of the key is stored.
     * The age is an SQL interval, so the timestamp uses the same clock as the checks in the application.
     */
    protected function seedReset(AcceptanceTester $I, string $username, string $key, string $age = '1 SECOND'): string
    {
        $personID = $this->personID($I, $username);

        $I->executeOnDatabase("INSERT INTO gibbonPersonReset (gibbonPersonID, `key`, timestamp) VALUES ($personID, '".hash('sha256', $key)."', DATE_SUB(NOW(), INTERVAL $age))");

        return $this->resetID($I, $personID);
    }

    /**
     * Removes reset requests for the test users, and restores the test parent account.
     */
    protected function cleanUp(AcceptanceTester $I): void
    {
        foreach ([self::PARENT_USERNAME, self::STUDENT_USERNAME] as $username) {
            $I->deleteFromDatabase('gibbonPersonReset', ['gibbonPersonID' => $this->personID($I, $username)]);
        }

        $I->updateFromDatabase('gibbonPerson', [
            'passwordStrong' => self::PARENT_HASH,
            'passwordStrongSalt' => self::PARENT_SALT,
            'passwordForceReset' => 'N',
            'failCount' => 0,
        ], ['username' => self::PARENT_USERNAME]);
    }
}
