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

use Gibbon\Domain\Behaviour\BehaviourGateway;
use Gibbon\Forms\Prefab\DeleteForm;

//Module includes
require_once __DIR__ . '/moduleFunctions.php';

if (isActionAccessible($guid, $connection2, '/modules/Behaviour/behaviour_manage_delete.php') == false) {
    // Access denied
    $page->addError(__('You do not have access to this action.'));
} else {
    //Get action with highest precendence
    $highestAction = getHighestGroupedAction($guid, $_GET['q'], $connection2);
    if ($highestAction == false) {
        $page->addError(__('The highest grouped action cannot be determined.'));
    } else {
        //Proceed!
        //Check if gibbonBehaviourID specified
        $gibbonBehaviourID = $_GET['gibbonBehaviourID'] ?? '';
        if ($gibbonBehaviourID == '') {
            $page->addError(__('You have not specified one or more required parameters.'));
        } else {
            $behaviourGateway = $container->get(BehaviourGateway::class);
            $result = [];
            if ($highestAction == 'Manage Behaviour Records_all') {
                $result = $behaviourGateway->getBehaviourDetails($session->get('gibbonSchoolYearID'), $gibbonBehaviourID);
            } elseif ($highestAction == 'Manage Behaviour Records_my') {
                $result = $behaviourGateway->getBehaviourDetailsByCreator($session->get('gibbonSchoolYearID'), $gibbonBehaviourID, $session->get('gibbonPersonID'));
            }

            if (empty($result)) {
                $page->addError(__('The selected record does not exist, or you do not have access to it.'));
            } else {
                $form = DeleteForm::createForm($session->get('absoluteURL').'/modules/'.$session->get('module')."/behaviour_manage_deleteProcess.php?type=".$_GET['type']);

                $form->addHiddenValue('gibbonBehaviourID', $gibbonBehaviourID);
                $form->addHiddenValue('gibbonPersonID', $_GET['gibbonPersonID']);
                $form->addHiddenValue('gibbonFormGroupID', $_GET['gibbonFormGroupID']);
                $form->addHiddenValue('gibbonYearGroupID', $_GET['gibbonYearGroupID']);          

	            echo $form->getOutput();
            }
        }
    }
}
?>
