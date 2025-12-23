# Universal PHP API

This project is a universal backend that can be extended to execute SQL queries and return JSON. It uses a database table to store the SQL statements, the application it's associated with, and other metadata. When the `data.php` endpoint receives the correct variables, it can execute that SQL and return the appropriate JSON.

## Features

*   **Universal:** Can be used with any application that can send JSON requests.
*   **Extendable:** New SQL queries can be added to the database without changing the code.
*   **Secure:** Uses a placeholder for authentication, which can be replaced with your own authentication mechanism.

## How it works

1.  An application sends a JSON request to the `data.php` endpoint.
2.  The `data.php` script authenticates the request.
3.  The script connects to the API database and retrieves the SQL query and target database connection information based on the `path` and `appID` from the request.
4.  The script connects to the target database and executes the retrieved SQL query, using the `args` from the request as parameters.
5.  The script formats the results as JSON (or a delimited string) and returns them.

## Setup

1.  **Copy the files:** Copy the files to your web server.
2.  **Create the API database:** Create a database to store the SQL queries. The table should have the following columns:
    *   `path` (varchar): The path to the SQL query.
    *   `appID` (varchar): The ID of the application that is allowed to execute the query.
    *   `SQL` (text): The SQL query to execute.
    *   `con` (varchar): The name of the target database connection (as defined in `dbinfo.php`).
3.  **Configure the database connections:** Edit the `dbinfo.php` file to add your database credentials.
4.  **Implement authentication:** Replace the placeholder authentication logic in `data.php` with your own authentication mechanism.

## Inbound JSON Form

The inbound JSON request should have the following format:

```json
{
  "path": "path/to/your/sql",
  "appID": "your_app_id",
  "options": "S",
  "args": "arg1|arg2|arg3"
}
```

*   `path`: The path to the SQL query in the API database.
*   `appID`: The ID of the application that is allowed to execute the query.
*   `options`: A string of options that control the output.
    *   `S`: Shows successful execution.
    *   `R`: Shows the number of results.
    *   `C`: Shows the number of columns.
    *   `T`: Shows the time to execute the queries.
    *   `W`: Retains whitespaces on database returns.
    *   `D`: Returns the payload as a delimited string instead of JSON.
*   `args`: A string of arguments to pass to the SQL query, separated by `|`.

## Example

To execute a SQL query with the path `users/get_all` and the appID `my_app`, you would send the following JSON request:

```json
{
  "path": "users/get_all",
  "appID": "my_app",
  "options": "SR",
  "args": ""
}
```

This would execute the SQL query stored in the `api_repository` table where the `path` is `users/get_all` and the `appID` is `my_app`. The response would be a JSON object containing the status of the query and the number of results.
