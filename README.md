# REDCap_API_Token_Survey
Replace the standard "Request API Token" button in projects with a link to a public survey. Optionally, add a record to the administrator ToDo List on survey submission

How to:
Create a project to capture the API token requests. Include a field for:
* Project ID for the token to be created against
* Project Title for the token to be created against
* Email address of the user requesting a token

Enter the field_names in the global configuration of the external module, as well as the public survey link for your new survey and the text to display on the new request button.
Optionally, add the project id of your new survey and the internal email the request should come from (likely your REDCap administrator email). Note, this email address isn't used to send any emails, it's just stored in your ToDo table as the internal request source.
External module should be enabled on all projects and hidden from non-administrators.

Global Configuration example:

![Example image](example_config.png)
