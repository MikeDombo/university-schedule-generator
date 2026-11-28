<?php
require_once '../config.php';

$validPasswords = ["maintainer" => "5AMdyuh4^BihhWWOKTuo"];
$validUsers = array_keys($validPasswords);

$user = empty($_SERVER['PHP_AUTH_USER']) ? '' : $_SERVER['PHP_AUTH_USER'];
$pass = empty($_SERVER['PHP_AUTH_PW']) ? '' : $_SERVER['PHP_AUTH_PW'];

$validated = (in_array($user, $validUsers)) && ($pass == $validPasswords[$user]);


function authenticate(){
	header('WWW-Authenticate: Basic realm="ImportExcel"');
	header('HTTP/1.0 401 Unauthorized');
	echo 'You must authenticate!';
	exit;
}

if (!isset($_SERVER['PHP_AUTH_USER'])) {
	authenticate();
}
else if($validated){
	date_default_timezone_set('UTC');
	if($_SERVER['REQUEST_METHOD'] == "POST"){
		if(!isset($_FILES["file"]) || !is_array($_FILES["file"]) || $_FILES["file"]["error"] !== UPLOAD_ERR_OK
			|| !is_uploaded_file($_FILES["file"]['tmp_name'])){
			http_response_code(400);
			echo "No file uploaded";
			exit;
		}

		// Only Excel 2007+ workbooks are supported by the importer
		$extension = strtolower(pathinfo($_FILES["file"]["name"], PATHINFO_EXTENSION));
		$isZip = file_get_contents($_FILES["file"]['tmp_name'], false, null, 0, 4) === "PK\x03\x04";
		if($extension !== "xlsx" || !$isZip){
			http_response_code(400);
			echo "Only .xlsx files may be uploaded";
			exit;
		}

		$forDate = isset($_POST["date"]) && is_string($_POST["date"]) ? trim($_POST["date"]) : "";
		if(!preg_match('/^[A-Za-z0-9 \/.-]{1,40}$/', $forDate)){
			http_response_code(400);
			echo "Invalid date. Use something like: Fall 2019";
			exit;
		}

		// The stored file name and extension are chosen by the server, never by the client
		$dateFormat = "Y-m-d\TH.i.s";
		$newFile = dirname(__FILE__) . '/' . date($dateFormat) . ".xlsx";
		if(!move_uploaded_file($_FILES["file"]['tmp_name'], $newFile)){
			http_response_code(500);
			echo "Unable to save uploaded file";
			exit;
		}
		include 'importExcel.php';
		importExcel($newFile);

		$dataInfo = ["lastDataUpdate" => date(UPDATE_DATE_FORMAT), "lastDataForDate" => $forDate];
		file_put_contents(DATA_INFO_FILE, json_encode($dataInfo));
	}
	else if($_SERVER['REQUEST_METHOD'] == "GET"){
		echo "<html><body>
		<form action='upload.php' method='post' enctype='multipart/form-data'>
			<input type='file' name='file'>
			<br/>
			<input type='text' name='date' placeholder='Ex. Fall 2019' value='Fall 2019'>
			<br/>
			<input type='submit'>
		</form>
		</body></html>";
	}
	exit;
}
authenticate();
