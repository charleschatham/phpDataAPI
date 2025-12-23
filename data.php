<?php
  /******************************************************
  Author: Charles Chatham
  Date: December 2025
  Purpose: General database API to retrive and execute SQL.
  Description:
  This API is designed to be a universal backend that can be extended to execute SQL queries and return JSON.
  It uses a database table to store the SQL statements, the application it's associated with, and other metadata.
  When this PHP endpoint receives the correct variables, it can execute that SQL and return the appropriate JSON.
  Current Constraints:
  - The security around what is being sent in is a concern. Using PDO or another more robust library would be prefable.
  - Dynamic queries such as UPDATE and INSERT are not available w/o utilizing stored procedures. This means that you will have to have
      two different SQL querries if you wanted to update in differing patterns.
      EX:
        UPDATE [TABLE_NAME] set [COLUMN_NAME] = [VALUE];
        UPDATE [TABLE_NAME] set [COLUMN_NAME] = [VALUE], [COLUMN_NAME] = [VALUE];
        These would be different SQL querries you would need to create even though the UPDATE staement can varry on the number of arguments it takes.
      In short, you will need to be explicit with each database action.
  - Security for or db connections should be more robust. Utilizing keys or some other way to offuscate our connection information would be prefable.
  Inbound JSON Form:
  path => this is the specifc entry you want to execute
  appid => this is what the request pertains to
  plDelim => optional. This allows you to set a delimiter for your payload. By default JSON is returned
  args => this is a string with values sedparated by | to fill in sql arguments
  ******************************************************/

  /*****************************
  * Requrired files 
  ******************************/
  //Utilities file include 
  require_once ('utilities.php');
  require_once('dbinfo.php');
  
  /****************************************************** 
  Set up and process inbound request
  ******************************************************/

  //start log for transaction 
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "------------------------------START TRANSACTION------------------------------\n", FILE_APPEND);
  $time_start = microtime();
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "Start Time: ".date('h:i:s')."\n", FILE_APPEND);

  //retrive inbound request
  $inbound = file_get_contents('php://input');

  //log inbound request
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "Raw request: " . $inbound."\n", FILE_APPEND);

  //convert request from JSON to an associative array
  $request = json_decode($inbound,true);

  /******************************************************
  * Authentication
  *
  * This is a placeholder for your authentication logic.
  * You should replace this with your own authentication
  * mechanism.
  ******************************************************/
  $authenticated = true; // set to true for now, It's pretty important you change this.
  if(!$authenticated){
    file_put_contents('./dataLog'.date("j.n.Y").'.log', "Request is not authenticated! Terminating process!", FILE_APPEND);
    echo '{"Status":"401"}';
    die();
  }

  //Log converted values
  file_put_contents('./dataLog'.date("j.n.Y").'.log',"Decoded Values: ". print_r($request,true)."\n", FILE_APPEND);

  //check to see if message recived was able to be decoded as JSON
  if (json_last_error() !== JSON_ERROR_NONE) {endProcess("ERROR: Bad request!", TRUE);}
  
  /****************************************************** 
  Connect to API db, get SQL to be executed / target for SQL
  ******************************************************/

  //querry api db for SQL and target info
  $con = getCon("API_DB");

  //check to see if we can connect to API db
  if(!$con){endProcess("ERROR: Cannot connect to API db!", TRUE);}
  
  //Prepare a statment using ? as our variables. This returns a results identifier referencing our SQL statment. 
  $pstmt = odbc_prepare($con, "SELECT SQL, con FROM [api_repository] where path = ? and appID = ?;");

  //Execute the satment utlizing our inbound path and appID. This fills in our refered pstmt's ?s. Returns bool on sucsess/failure.
  $exe = odbc_execute($pstmt, array($request[path], $request[appID]));

  //Check to see if our SQL executed properly. 
  if(!$exe){endProcess("ERROR: Failed to retrive data from API db!", TRUE);}

  //parse results
  $targetCon = trim(odbc_result($pstmt,"con"));
  $targetSQL = trim(odbc_result($pstmt,"SQL"));

  //Log target and SQL, Note: you don't have to log all of this, but is useuful for verbos debugging. 
  file_put_contents('./dataLog'.date("j.n.Y").'.log',"The target db is: ". $targetCon ."\n", FILE_APPEND);
  file_put_contents('./dataLog'.date("j.n.Y").'.log',"SQL retreaved: ". $targetSQL ."\n", FILE_APPEND);
 
  //Make sure API db returned results
  if(strlen($targetCon) == 0 || strlen($targetSQL) == 0){endProcess("ERROR: Failed to connect to target db!", TRUE);}
 
  //reuse the API DB connection or get a new connection to the target db
  $targetCon = $targetCon == "API_DB" ? $con : getCon($targetCon);

  //Log error if a connection to target cannot be established.
  if(!$targetCon){endProcess("ERROR: Failed to connect to target db!", TRUE);}

  /****************************************************** 
  Execute SQL aganst target
  ******************************************************/

  // This section of the script is responsible for executing the SQL query against the target database.
  // It first explodes the inbound string of arguments into an array.
  // Then, it iterates through the array and replaces the "?" placeholders in the SQL query with the arguments.
  // Finally, it executes the SQL query and checks for errors.

  //Explode inbound string into an array
  $params = explode("|",$request['args']);

  //log parameters
  file_put_contents('./dataLog'.date("j.n.Y").'.log',"Param Values: ". print_r($params,true) ."\n", FILE_APPEND);

  //Build sql to be executed using parameters
  foreach($params as $thisParam){

    //Clean input parameters - TBD

    //replace ? with the parameter 
    $targetSQL = preg_replace("/[?]/",$thisParam, $targetSQL,1);
  }

  //log SQL to be executed
  file_put_contents('./dataLog'.date("j.n.Y").'.log',"SQL to be executed: ". $targetSQL ."\n", FILE_APPEND);

  //execute SQL
  $tExe = odbc_exec($targetCon, $targetSQL);

  //Check to see if our SQL executed properly. 
  if(!$tExe){endProcess("ERROR: SQL failed to execute properly!", TRUE);}
 
  /****************************************************** 
  Prepare Reults
  Options: 
  "S": Shows sucsessfule execution, usefuel for insert statments.
  "R": Shows the number of results. Note: This is for only this execution. 
  "C": Shows the number of columns.
  "T": Time to execute querries. Note: This does not account of network latency. 
  "W": Retains whitespaces on database returns 
  ******************************************************/

  // This section of the script is responsible for preparing the results of the SQL query.
  // It first calculates the total execution time.
  // Then, it builds an array that holds the response.
  // It adds information to the response based on the options that were passed in the inbound request.
  // Finally, it sends the response as a JSON object.

  //Transactions are complete, calculate total time 
  $time_end = microtime();
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "End Time: ".date('h:i:s')."\n", FILE_APPEND);
  $total_time = abs($time_end - $time_start);

  //Build an array that holds the responce
  $responceArr = [];
  header('Content-Type: application/json');
  header('Access-Control-Allow-Origin: *');

  //start adding information based on options
  $options = $request[options];

  //log options
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "Options are: ". $options ."\n", FILE_APPEND);

  //STRPOS will return a postion of 0 for the first element of a string. This offsets that by one so we can read our first option as true. 
  $options = " " . $options;

  //Sucsess is visable. 
  if(strpos($options, "S")){$responceArr = ass_push($responceArr, "Status", "Sucsess");}

  //Nuber of results
  if(strpos($options, "R")){$responceArr = ass_push($responceArr, "NumResults", odbc_num_rows($tExe));}

  //Log number of results
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "Row's affected/returned: ". odbc_num_rows($tExe) ."\n", FILE_APPEND);

  //Nuber of cloumns
  if(strpos($options, "C")){$responceArr = ass_push($responceArr, "NumCol", odbc_num_fields($tExe));}

  //Log number of coluns
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "Row's affected/returned: ". odbc_num_fields($tExe) ."\n", FILE_APPEND);

  //Time to execute 
  if(strpos($options, "T")){$responceArr = ass_push($responceArr, "Time", $total_time);}

  //Log time
  file_put_contents('./dataLog'.date("j.n.Y").'.log', "Executed in ".$total_time." seconds.\n", FILE_APPEND);

  //Retain whitespace, by default we remove whitespace
  $whiteSpace=1;
  if(strpos($options, "W")){$whiteSpace=0;}

  //Payload
  //Build a plain string else JSON
  if(strpos($options, "D")){
    $paylaodString = "";
    $payloadDelimiter = $request[payloadDelimiter] ? $request[payloadDelimiter] : $payloadDelimiter = ",";
    while($row = odbc_fetch_array($tExe)){
        if($whiteSpace){
            $row = cleanWS($row);
        }
        $paylaodString = $paylaodString . implode($payloadDelimiter, $row);
    }
    $responceArr = ass_push($responceArr, "Payload", $paylaodString);
  }else{
    $count = 1;
    while($row = odbc_fetch_array($tExe)){
        if($whiteSpace){
            $row = cleanWS($row);
        }
    $responceArr = ass_push($responceArr, $count, $row);
    $count++;
  }}

  //Send responce
  echo json_encode($responceArr);

  //Create ending log 
  endProcess();

  /******************************************************
  * Functions
  ******************************************************/

  //function to remove whitespace from the value of an assocative array
  function cleanWS($dirty){
    $a = array_map('trim', array_keys($dirty));
    $b = array_map('trim', $dirty);
    $clean = array_combine($a, $b);
    return $clean;
  }

  //function to push onto assocative array
  function ass_push($array, $key, $value){
    $array[$key] = $value;
    return $array;
  }

  //get db connection
  function getCon($target){
    $con = NULL;
    $name = $GLOBALS["db"][$target]["name"];
    $user = $GLOBALS["db"][$target]["user"];
    $pass = $GLOBALS["db"][$target]["pass"];
    $con = odbc_connect($name,$user,$pass);
    return $con;
  }

  //final logs / die on error
  function endProcess($message = "Process terminated without error.", $die = FALSE){
    file_put_contents('./dataLog'.date("j.n.Y").'.log', $message . "\n", FILE_APPEND);
    file_put_contents('./dataLog'.date("j.n.Y").'.log', "------------------------------END TRANSACTION------------------------------\n\n", FILE_APPEND);

    if($die){
      $responceArr = ["Status" => "Fail"];
      $responceString = json_encode($responceArr);
      echo $responceString;
      die();
    }
  }
?>