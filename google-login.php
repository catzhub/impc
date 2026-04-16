<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);

ob_start();

require 'db/dbconnect.php';
require 'include/activity_log.php';

header('Content-Type: application/json');

ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);

session_start();


/* ============================
   READ INPUT
============================ */

$data = json_decode(
  file_get_contents("php://input"),
  true
);

if (!isset($data['credential'])) {

  echo json_encode([
    "status"=>"error",
    "message"=>"Missing credential"
  ]);

  exit;

}


/* ============================
   VERIFY GOOGLE TOKEN
============================ */

$credential = $data['credential'];

$verify_url =
"https://oauth2.googleapis.com/tokeninfo?id_token=" .
$credential;

$ch = curl_init();

curl_setopt($ch, CURLOPT_URL, $verify_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);

curl_close($ch);

if ($response === FALSE) {

  echo json_encode([
    "status"=>"error",
    "message"=>"Token verification failed"
  ]);

  exit;

}

$payload =
json_decode($response, true);

if (!$payload) {

  echo json_encode([
    "status"=>"error",
    "message"=>"Invalid Google token"
  ]);

  exit;

}


/* ============================
   VALIDATE CLIENT ID
============================ */

$client_id =
"807074098909-kc1e2cgru1igpcal28oaodap0ie4ris6.apps.googleusercontent.com";

if ($payload['aud'] !== $client_id) {

  echo json_encode([
    "status"=>"error",
    "message"=>"Invalid client ID"
  ]);

  exit;

}


/* ============================
   EXTRACT GOOGLE DATA
============================ */

$email     = $payload['email'];
$name      = $payload['name'];
$picture   = $payload['picture'];
$google_id = $payload['sub'];


/* ============================
   GET MEMBER + USER + ROLE
============================ */

$stmt =
$conn->prepare(

"SELECT

  m.member_id,
  m.email,

  u.user_id,
  u.google_id,
  u.category_id,

  uc.category_name,

  o.position_id,
  p.position_name,
  o.sub_position

FROM members m

LEFT JOIN users u
ON u.email = m.email

LEFT JOIN user_categories uc
ON uc.category_id = u.category_id

LEFT JOIN officials o
ON o.member_id = m.member_id
AND o.status='active'

LEFT JOIN positions p
ON p.position_id = o.position_id

WHERE
  m.email=?
  AND m.status='active'

LIMIT 1"

);

$stmt->bind_param(
  "s",
  $email
);

if (!$stmt->execute()) {

  echo json_encode([
    "status"=>"error",
    "message"=>"Database error"
  ]);

  exit;

}

$result =
$stmt->get_result();

$user =
$result->fetch_assoc();


/* ============================
   UNAUTHORIZED EMAIL
============================ */

if (!$user) {

  echo json_encode([
    "status"=>"error",
    "message"=>"Unauthorized email"
  ]);

  exit;

}


/* ============================
   DETECT ROLES
============================ */

$is_official = false;
$is_bod = false;
$is_credit = false;

if (!empty($user['position_id'])) {

  $is_official = true;

  if (
    stripos(
      $user['position_name'],
      "Board"
    ) !== false
  ) {

    $is_bod = true;

  }

  if (
    stripos(
      $user['position_name'],
      "Credit"
    ) !== false
  ) {

    $is_credit = true;

  }

}


/* ============================
   SAVE GOOGLE INFO IF NEW
============================ */

if (empty($user['google_id'])) {

  $stmt =
  $conn->prepare(

  "UPDATE users
   SET google_id=?,
       full_name=?,
       profile_picture=?
   WHERE user_id=?"

  );

  $stmt->bind_param(
    "sssi",
    $google_id,
    $name,
    $picture,
    $user['user_id']
  );

  $stmt->execute();

}


/* ============================
   UPDATE LAST LOGIN
============================ */

$stmt =
$conn->prepare(

"UPDATE users
 SET last_login=NOW()
 WHERE user_id=?"

);

$stmt->bind_param(
  "i",
  $user['user_id']
);

$stmt->execute();


/* ============================
   LOG ACTIVITY
============================ */

logActivity(

  $conn,

  "user_login",

  $email,

  $user['user_id'] ?? 0

);


/* ============================
   CREATE SESSION
============================ */

$_SESSION['user_id'] =
$user['user_id'] ?? 0;

$_SESSION['member_id'] =
$user['member_id'];

$_SESSION['user_email'] =
$email;

$_SESSION['user_name'] =
$name;

$_SESSION['user_picture'] =
$picture;

$_SESSION['user_role'] =
$user['category_name'];

/* Official info */

$_SESSION['position_id'] =
$user['position_id'];

$_SESSION['position_name'] =
$user['position_name'];

$_SESSION['sub_position'] =
$user['sub_position'];

$_SESSION['is_official'] =
$is_official;

$_SESSION['is_bod'] =
$is_bod;

$_SESSION['is_credit'] =
$is_credit;


/* Security */

session_regenerate_id(true);


/* ============================
   REDIRECT
============================ */

$redirect =
"members/member_loans.php";

/* Admin override */

if (
  strtolower(
    $user['category_name'] ?? ''
  ) === 'admin'
) {

  $redirect =
  "dashboard.php";

}


/* ============================
   RETURN RESPONSE
============================ */

ob_clean();

echo json_encode([
  "status"=>"success",
  "redirect"=>$redirect
]);

exit;