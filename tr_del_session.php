<?php
 include_once("./connect_inc.php");
 if($_GET['conf']=="GO")
 {
   $req_del = "DELETE FROM `sessions` WHERE `sessions`.`id` = ".$_GET['id'];
   //echo $req_ins;
   mysqli_query($con, $req_del);
   header("Location: ./index.php#&ui-state=dialog");
 }
 else {
   echo "<h1>Tu veux vraiment supprimer cette playlist? </h1>";
   echo "<a href='?id=".$_GET['id']."&session=".$_GET['session']."&conf=GO'><h2>OUI</h2</a>";
 }
 ?>
