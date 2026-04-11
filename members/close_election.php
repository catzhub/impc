<?php

session_start();
require '../db/dbconnect.php';

if (!isset($_GET['id'])) {
  die("Invalid Election");
}

$election_id = intval($_GET['id']);



/* STEP 1 — CLOSE ELECTION */

$stmt = $conn->prepare(

"UPDATE elections
 SET status='Close'
 WHERE election_id=?"

);

$stmt->bind_param("i", $election_id);
$stmt->execute();



/* STEP 2 — INSERT WINNERS INTO officials */

$sql = "

INSERT INTO officials
(
  member_id,
  position_id,
  election_id,
  appointment_type,
  term_start,
  term_end,
  status
)

SELECT
  ranked.member_id,
  ranked.position_id,
  ?,
  'Elected',
  CURDATE(),
  DATE_ADD(CURDATE(), INTERVAL 1 YEAR),
  'Active'

FROM (

  SELECT
    c.member_id,
    c.position_id,

    COUNT(v.vote_id) AS total_votes,

    ROW_NUMBER() OVER (

      PARTITION BY c.position_id

      ORDER BY COUNT(v.vote_id) DESC

    ) AS rank_no

  FROM candidates c

  LEFT JOIN votes v

    ON v.candidate_id = c.candidate_id

  WHERE c.election_id = ?

  GROUP BY
    c.member_id,
    c.position_id

) ranked

JOIN positions p

  ON p.position_id = ranked.position_id

WHERE ranked.rank_no <= p.max_vote

";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
  "ii",
  $election_id,
  $election_id
);

$stmt->execute();



$_SESSION['msg'] = "closed";

header("Location: elections.php");
exit();

?>
