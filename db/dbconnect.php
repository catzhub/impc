<?php  

$server="localhost";
$username="tnrmssks25";
// $username="root";
$password="Mn3m0n1cs_18";
// $password="";
$dbname="tnrmssks25_impc"; 

//create connection
$conn=new mysqli($server, $username,$password,$dbname);

if ($conn->connect_error) {

  error_log(
    "DB Connection Failed: " .
    $conn->connect_error
  );

  header('Content-Type: application/json');

  echo json_encode([
    "status"=>"error",
    "message"=>"Database connection failed"
  ]);

  exit;

}

?>