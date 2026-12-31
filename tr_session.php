<?php
include_once("./connect_inc.php");


  $hash = substr(sha1($_POST['nom']."fef8g6eh6i"), 10, 16);

 $req_ins = "INSERT INTO `sessions`(`nom`, `hash`, `public`) VALUES ('".addslashes($_POST['nom'])."', '".$hash."', '".$_POST['public']."' )";
 //echo $req_ins;
 mysqli_query($con, $req_ins);


header("Location: ./index.php?session=".$hash);

 ?>
