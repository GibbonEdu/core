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

use Gibbon\Data\Validator;
use Gibbon\Domain\FormalAssessment\InternalAssessmentColumnGateway;
use Gibbon\Contracts\Filesystem\FileHandler;
use Gibbon\Services\Format;

require_once __DIR__ . '/../../gibbon.php';

$_POST = $container->get(Validator::class)->sanitize($_POST);

$gibbonCourseClassID = $_GET['gibbonCourseClassID'] ?? '';
$gibbonInternalAssessmentColumnID = $_GET['gibbonInternalAssessmentColumnID'] ?? '';
$URL = $session->get('absoluteURL').'/index.php?q=/modules/'.getModuleName($_GET['address'])."/internalAssessment_manage_edit.php&gibbonInternalAssessmentColumnID=$gibbonInternalAssessmentColumnID&gibbonCourseClassID=$gibbonCourseClassID";

if (isActionAccessible($guid, $connection2, '/modules/Formal Assessment/internalAssessment_manage_edit.php') == false) {
    $URL .= '&return=error0';
    header("Location: {$URL}");
    exit;
} else {
    if (empty($_POST)) {
        $URL .= '&return=error3';
        header("Location: {$URL}");
        exit;
    } else {
        //Proceed!
        //Check if gibbonInternalAssessmentColumnID and gibbonCourseClassID specified
        if ($gibbonInternalAssessmentColumnID == '' or $gibbonCourseClassID == '') {
            $URL .= '&return=error1';
            header("Location: {$URL}");
            exit;
        } else {
            $result = $container->get(InternalAssessmentColumnGateway::class)->selectBy(['gibbonInternalAssessmentColumnID' => $gibbonInternalAssessmentColumnID, 'gibbonCourseClassID' => $gibbonCourseClassID]);

            if ($result->rowCount() != 1) {
                $URL .= '&return=error2';
                header("Location: {$URL}");
                exit;
            } else {
                $row = $result->fetch();
                $partialFail = false;

                //Validate Inputs
                $name = $_POST['name'] ?? '';
                $description = $_POST['description'] ?? '';
                $type = $_POST['type'] ?? '';
                //Sort out attainment
                $attainment = $_POST['attainment'] ?? '';
                if ($attainment == 'N') {
                    $gibbonScaleIDAttainment = null;
                } else {
                    $gibbonScaleIDAttainment = !empty($_POST['gibbonScaleIDAttainment']) ? $_POST['gibbonScaleIDAttainment'] : null;
                }
                //Sort out effort
                $effort = $_POST['effort'] ?? '';
                if ($effort == 'N') {
                    $gibbonScaleIDEffort = null;
                } else {
                    $gibbonScaleIDEffort = !empty($_POST['gibbonScaleIDEffort']) ? $_POST['gibbonScaleIDEffort'] : null;
                }
                $comment = $_POST['comment'] ?? '';
                $uploadedResponse = $_POST['uploadedResponse'] ?? '';
                $completeDate = $_POST['completeDate'] ?? '';
                if ($completeDate == '') {
                    $completeDate = null;
                    $complete = 'N';
                } else {
                    $completeDate = Format::dateConvert($completeDate);
                    $complete = 'Y';
                }
                $viewableStudents = $_POST['viewableStudents'] ?? '';
                $viewableParents = $_POST['viewableParents'] ?? '';
                $gibbonPersonIDLastEdit = $session->get('gibbonPersonID');

                $fileMetaData = null;
                
                if (!empty($_FILES['file']['tmp_name'])) {
                    $fileUploader = new Gibbon\FileUploader($pdo, $session);

                    $file = (isset($_FILES['file']))? $_FILES['file'] : null;

                    // Upload the file, return the /uploads relative path
                    $attachment = $fileUploader->uploadFromPost($file, $name);

                    if (empty($attachment)) {
                        $partialFail = true;
                    } else {
                        $fileMetaData = $fileUploader->getFileMetaData($attachment);
                        if (!empty($fileMetaData) && !empty($row['attachment'])) {
                            $fileMetaData['previousFilePath'] = $row['attachment'];
                        }
                    }
                } else {
                    // Remove the attachment if it has been deleted, otherwise retain the original value
                    $attachment = empty($_POST['attachment']) ? null : $row['attachment'];
                }

                if ($name == '' or $description == '' or $type == '' or $viewableStudents == '' or $viewableParents == '') {
                    $URL .= '&return=error1';
                    header("Location: {$URL}");
                    exit;
                } else {
                    //Write to database
                    try {
                        $data = array('gibbonCourseClassID' => $gibbonCourseClassID, 'name' => $name, 'description' => $description, 'type' => $type, 'attainment' => $attainment, 'gibbonScaleIDAttainment' => $gibbonScaleIDAttainment, 'effort' => $effort, 'gibbonScaleIDEffort' => $gibbonScaleIDEffort, 'comment' => $comment, 'uploadedResponse' => $uploadedResponse, 'completeDate' => $completeDate, 'complete' => $complete, 'viewableStudents' => $viewableStudents, 'viewableParents' => $viewableParents, 'attachment' => $attachment, 'gibbonPersonIDLastEdit' => $gibbonPersonIDLastEdit, 'gibbonInternalAssessmentColumnID' => $gibbonInternalAssessmentColumnID);
                        $sql = 'UPDATE gibbonInternalAssessmentColumn SET gibbonCourseClassID=:gibbonCourseClassID, name=:name, description=:description, type=:type, attainment=:attainment, gibbonScaleIDAttainment=:gibbonScaleIDAttainment, effort=:effort, gibbonScaleIDEffort=:gibbonScaleIDEffort, comment=:comment, uploadedResponse=:uploadedResponse, completeDate=:completeDate, complete=:complete, viewableStudents=:viewableStudents, viewableParents=:viewableParents, attachment=:attachment, gibbonPersonIDLastEdit=:gibbonPersonIDLastEdit WHERE gibbonInternalAssessmentColumnID=:gibbonInternalAssessmentColumnID AND gibbonCourseClassID=:gibbonCourseClassID';
                        $result = $connection2->prepare($sql);
                        $result->execute($data);
                    } catch (PDOException $e) {
                        $URL .= '&return=error2';
                        header("Location: {$URL}");
                        exit;
                    }

                    $fileHandler = $container->get(FileHandler::class);
                    // Handle file deletion when user removes attachment
                    if (empty($attachment) && !empty($row['attachment'])) {
                        $deleted = $fileHandler->deleteFile('gibbonInternalAssessmentColumn', $gibbonInternalAssessmentColumnID, 'attachment');
                    }

                    // Record file tracking
                    if (!empty($fileMetaData) && !empty($gibbonInternalAssessmentColumnID)) {
                        $gibbonFileID = $fileHandler->recordFileUpload($fileMetaData, 'gibbonInternalAssessmentColumn', $gibbonInternalAssessmentColumnID, 'attachment');

                        if (empty($gibbonFileID)) {
                            $partialFail = true;
                        }
                    }

                    if ($partialFail == true) {
                        $URL .= '&return=warning1';
                        header("Location: {$URL}");
                        exit;
                    } else {
                        $URL .= '&return=success0';
                        header("Location: {$URL}");
                        exit;
                    }
                }
            }
        }
    }
}
