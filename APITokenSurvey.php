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
			$this->log('No matching ui_id for username found');
            return 0;
        }
	}
	
	protected function getSurveyUrl($project_id)
	{
		$result = $this->query("
			select project_id, hash
			from (
				select s.project_id, h.hash
				from redcap_surveys s
				join redcap_surveys_participants h
					on s.survey_id = h.survey_id
				join redcap_metadata m
					on m.project_id = s.project_id
					and m.form_name = s.form_name
					and field_order = 1
				where participant_email is null
				  and s.project_id = ?
				limit 100
			) a
			order by rand()
			limit 1",
			[$project_id]
		);
		
		if ($row = $result->fetch_assoc()) {
			$hash = $this->escape($row['hash']);
			return APP_PATH_SURVEY_FULL . "?s=" . $hash;
		} else {
			$this->log('Unable to get public survey url');
			return "";
		}
	}

    protected function insertToDo($ui_id, $username, $project_id, $comment): void
    {
        // Add ToDo record
        $this->query("
            INSERT INTO redcap_todo_list (request_from, request_to, todo_type, status, request_time, project_id, comment)
                VALUES (?, NULL, ?, ?, NOW(), ?, ?)",
            [$ui_id, 'token access', 'pending', $project_id, $comment]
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

	
	public function redcap_every_page_top($project_id): void
    {
		// Automatically expand survey instructions
		$request_project_id = $this->getSystemSetting('request-project-id');
		
		if ($project_id == $request_project_id) {
			?> <script> window.onload = function() { $('#surveyinstructions').show();$('#surveyinstructions-reveal').remove(); }</script> <?php
		}
		
		// Replace Request API Token button with Survey Link
		if (PAGE == 'API/project_api.php') {
				
            // Request project title
            $project_title = $this->getTitle();

            // System variables
			$request_button_text = $this->getSystemSetting('request-button-text');
			//$request_project_id = $this->getSystemSetting('request-project-id');
            $prefill_project_id = $this->getSystemSetting('prefill-project-id');
            $prefill_project_title = $this->getSystemSetting('prefill-project-title');
            $prefill_username = $this->getSystemSetting('prefill-username');
			
			$survey_link = $this->getSurveyUrl($request_project_id);            

            // Check mandatory module parameters
            if (empty($request_button_text) or empty($request_project_id) or empty($prefill_project_id) or empty($prefill_project_title) or empty($prefill_username) or $survey_link == "") {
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
        $request_project_id = $this->getSystemSetting('request-project-id');		
		$enable_todo_entry = $this->getSystemSetting('enable-todo-entry');
		$todo_form_name = $this->getSystemSetting('todo-form-name');
		$todo_comment_field = $this->getSystemSetting('todo-comment-field');

        if ($project_id == $request_project_id && $enable_todo_entry && $instrument == $todo_form_name) {
			
			// System variables
			$prefill_username = $this->getSystemSetting('prefill-username');
            $prefill_project_id = $this->getSystemSetting('prefill-project-id');
			
			if (empty($prefill_username) or empty($prefill_project_id)) {
                $this->log('Missing mandatory module parameters');
            } else {
				// Get entered record
				$record_data = json_decode(REDCap::getData($project_id, 'json', $record, null, $event_id, $group_id, true, false, true, null, true), true);
				
				// Get ui_id based on username
				$username = $record_data[0][$prefill_username];
				$ui_id = $this->getUiIdFromUsername($username);

                // Get Project ID
                $token_project_id = $record_data[0][$prefill_project_id];
				
				// ToDo Comment
				$todo_comment_contents = $record_data[0][$todo_comment_field];
				if (empty($todo_comment_contents)) {
					$todo_comment = 'Record Id: ' . $record;
				} else {
					$todo_comment = 'Record Id: ' . $record . ', Comment: ' . $todo_comment_contents;
				}

                if ($ui_id == 0) {
                    $this->log('Invalid username: ' . $username);
                } else {
                    // Existing ToDo
                    if ($this->getToDo($ui_id, $project_id) > 0) {
                        $this->log('Existing ToDo record found');
                    } else {
                        // Create ToDo record
                        $this->insertToDo($ui_id, $username, $token_project_id, $todo_comment);
                    }
                }
			}
		}
	}
}