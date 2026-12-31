<?php
include("./connect_inc.php");
$req="SELECT * FROM `playlist` ";

$res = mysqli_query($con, $req);
$str ="";
while($row = mysqli_fetch_assoc($res))
{
  $str_list .= "<tr><td><a href='index.php?id=".$row['id']."' target='_parent'>".$row['id']."</a></td><td>".$row['title']."</td><td>".$row['yt_code']."</td><td>".$row['duree']."</td></tr>";
}
 ?>
 <!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
         "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
 <html xmlns="http://www.w3.org/1999/xhtml">
 <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Open+Sans:300,400,700">
 <link rel="stylesheet" href="./jquery/css/themes/default/jquery.mobile-1.4.5.min.css">
 <link rel="stylesheet" href="./jquery/_assets/css/jqm-demos.css">
 <script src="./jquery/js/jquery.js"></script>
 <script src="./jquery/_assets/js/index.js"></script>
 <script src="./jquery/js/jquery.mobile-1.4.5.min.js"></script>
 <head>
 	<title>Le Garage Moderne - Ateliers Associatifs - JUKEBOX input</title>
 	<meta http-equiv="content-type"
 		content="text/html;charset=utf-8" />
     <meta name="description" content="jukebox">
   <meta name="keywords" content="jukebox">
   <meta name="author" content="Le Garage Moderne">
   <style>
   *{font-family:arial;}
   .in{width:60%;min-height:30px;padding:10px; border: solid thin #000000;background-color: #cacaca;font-size: 20px}
   </style>

 </head>
 <body>
 <form action="play_tr.php" method="post" target="_self">
  URL à rentrer dans la playlist <br/><input class="in" type="text" name="url" placeholder="https://www.youtube.com/watch?v=IwOfCgkyEj0">
  <br/>
  <input class="in" type="text" name="title" placeholder="title"><br/>
  <input class="in" type="submit" value="GO">
</form><br/><br/>
 </body>
 </html>
