# REDCap_API_Token_Survey
Replace the standard "Request API Token" button in projects with a link to a public survey. Optionally, add a record to the administrator ToDo List on survey submission

How to:
Create a project to capture the API token requests. Include a field for:
* Project ID for the token to be created against
* Project Title for the token to be created against
* Email address of the user requesting a token

In the Global Configuration for the external module, enter the project id of your new survey, the three survey field names above, as well as the text to display on the new request button.
Optionally, check the Create ToDo Entry and enter the form name of the instrument participants will submit to request an API token to automatically add an entry to the Control Panel ToDo list when a submission is made to your project.
Note: This is not the instrument name / label. Look for the value in brackets in your Codebook. 
External module should be enabled on all projects and hidden from non-administrators.

Global Configuration example:

![Example image](example_config.png)
