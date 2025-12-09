<?php

namespace HNE\APITokenSurvey;

use ExternalModules\AbstractExternalModule;
use REDCap;

class APITokenSurvey extends AbstractExternalModule
{
	protected function getUiIdFromUsername($username)
	{
		// Get ui_id based on username
		$result = $this->query("SELECT ui_id FROM redcap_user_information WHERE username = ?",
            [$username]
		);
		if ($row = $result->fetch_assoc()) {
			return $row['ui_id'];
		} else {
            return 0;
        }
	}

    protected function insertToDo($ui_id, $username, $email, $project_id, $comment): void
    {
        // Add ToDo record
        $this->query("
            INSERT INTO redcap_todo_list (request_from, request_to, todo_type, status, request_time, project_id, comment)
                VALUES (?, ?, ?, ?, NOW(), ?, ?)",
            [$ui_id, $email, 'token access', 'pending', $project_id, $comment]
        );

        // Add action_url to new record
        if (db_insert_id() > 0) {
            $request_id = db_insert_id();
            $todo_url = 'https://' . SERVER_NAME . APP_PATH_WEBROOT . 'ControlCenter/user_api_tokens.php?action=createToken&api_username=' . $username . '&api_pid=' . $project_id . '&request_id=' . $request_id;

            $this->query("UPDATE redcap_todo_list SET action_url = ? WHERE request_id = ?",
                [$todo_url, $request_id]);
        }
    }

    protected function getToDo($ui_id, $project_id)
    {
        // Existing pending API token request
        $result = $this->query("
            select count(1) as todo_count from redcap_todo_list where status = 'pending' and request_from = ? and project_id = ? and todo_type = 'token access';",
            [$ui_id, $project_id]
        );
        if ($row = $result->fetch_assoc()) {
            return $row['todo_count'];
        } else {
            return 0;
        }
    }

	// Replace Request API Token button with Survey Link
	public function redcap_every_page_top($project_id): void
    {
		if (PAGE == 'API/project_api.php') {
				
            // Request project title
            $project_title = $this->getTitle();

            // System variables
            $survey_link = $this->getSystemSetting('request-survey-link');
            $prefill_project_id = $this->getSystemSetting('prefill-project-id');
            $prefill_project_title = $this->getSystemSetting('prefill-project-title');
            $prefill_username = $this->getSystemSetting('prefill-username');
            $request_button_text = $this->getSystemSetting('request-button-text');

            // Check mandatory module parameters
            if (empty($survey_link) or empty($request_button_text) or empty($prefill_project_id) or empty($prefill_project_title) or empty($prefill_username)) {
                $this->log('Missing mandatory module parameters');
            } else {

                // Javascript init
                $this->getJavascriptModuleObjectName();
                $this->initializeJavascriptModuleObject();

                // Get ui_id based on username
                $ui_id = $this->getUiIdFromUsername(USERID);

                // Existing ToDo
                if ($this->getToDo($ui_id, $project_id) > 0) {
                    ?>
                        <script> console.log('todo found'); </script>
                        <style> .chklistbtn button{display:none;} </style>
                    <?php
                }
                // Existing ToDo not found
                else {
                    ?>
                        <style>.chklistbtn button{display:none;} .custombutton{display:inline-block !important;}</style>
                        <script>
                            window.onload = function() {
                                // Pass constants from php
                                const surveyLink = '<?php echo $survey_link; ?>';
                                const requestButtonText = '<?php echo $request_button_text; ?>';

                                // POST Body
                                const postData = {
                                    <?php echo $prefill_project_id; ?>: '<?php echo $project_id; ?>',
                                    <?php echo $prefill_project_title; ?>: '<?php echo $project_title; ?>',
                                    <?php echo $prefill_username; ?>: '<?php echo USERID; ?>'
                                }

                                // Create Form
                                let customForm = document.createElement('form');
                                customForm.id = 'customForm';
                                customForm.method = 'POST';
                                customForm.action = surveyLink;
                                customForm.target = '_blank';

                                // Parse POST Body
                                for (const key in postData) {
                                    if (postData.hasOwnProperty(key)) {
                                        const input = document.createElement('input');
                                        input.type = 'hidden';
                                        input.name = key;
                                        input.value = postData[key];
                                        customForm.appendChild(input);
                                    }
                                }

                                // Create button
                                const apiDummyContainer = document.getElementById('apiReqBoxId');
                                const customButton = document.createElement('button');
                                customButton.type = 'submit';
                                customButton.id = 'customButton';
                                customButton.setAttribute('name', '__prefill');
                                customButton.classList.add('custombutton', 'jqbuttonmed', 'ui-button', 'ui-corner-all', 'ui-widget');
                                customButton.textContent = requestButtonText;

                                apiDummyContainer.appendChild(customForm);
                                customForm.appendChild(customButton);
                            }
                        </script>
                    <?php
                }
            }
		}
	}
	
	// Add ToDo record
	public function redcap_survey_complete($project_id, $record, $instrument, $event_id, $group_id, $survey_hash, $response_id, $repeat_instance): void
    {
		// Completed Survey is API Token Request and ToDo is enabled
        $enable_todo_entry = $this->getSystemSetting('enable-todo-entry');
        $request_survey_id = $this->getSystemSetting('request-survey-id');

        if ($project_id == $request_survey_id && $enable_todo_entry) {
			
			// System variables
			$prefill_username = $this->getSystemSetting('prefill-username');
            $prefill_project_id = $this->getSystemSetting('prefill-project-id');
			$todo_admin_email = $this->getSystemSetting('todo-admin-email');
			
			if (empty($prefill_username) or empty($prefill_project_id) or empty($todo_admin_email)) {
                $this->log('Missing mandatory module parameters');
            } else {
				// Get entered record
				$record_data = json_decode(REDCap::getData($project_id, 'json', $record, null, $event_id, $group_id, true, false, true, null, true), true);
				
				// Get ui_id based on username
				$username = $record_data[0][$prefill_username];
				$ui_id = $this->getUiIdFromUsername($username);

                // Get Project ID
                $request_project_id = $record_data[0][$prefill_project_id];

                $todo_comment = 'Record Id: ' . $record;

                if ($ui_id == 0) {
                    $this->log('Invalid username: ' . $username);
                } else {
                    // Existing ToDo
                    if ($this->getToDo($ui_id, $project_id) > 0) {
                        $this->log('Existing ToDo record found');
                    } else {
                        // Create ToDo record
                        $this->insertToDo($ui_id, $username, $todo_admin_email, $request_project_id, $todo_comment);
                    }
                }
			}
		}
	}
}