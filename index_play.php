<?php

include("./connect_inc.php");

if(!empty($_GET['session']))
{
  $endreq_session = "`hash` = '".$_GET['session']."'";

// choix de session
$req_sess="SELECT * FROM `sessions` WHERE ".$endreq_session." LIMIT 1";

$res_sess = mysqli_query($con, $req_sess);
$row_sess = mysqli_fetch_assoc($res_sess);

$req_sess_list="SELECT * FROM `sessions`";

$res_sess_list = mysqli_query($con, $req_sess_list);
while($row_sess_list = mysqli_fetch_assoc($res_sess_list))
{
  $list_playlists .= "<tr><th>
  <a href='./index.php?session=".$row_sess_list['hash']."&adm=".$_GET['adm']."'>".$row_sess_list['nom']."</a></th><th>&nbsp;</th><th><a class='ui-btn ui-shadow ui-corner-all ui-icon-delete ui-btn-icon-notext ui-btn-b ui-btn-inline' href='tr_del_session.php?id=".$row_sess_list['id']."' target='self'>".$row_sess_list['id']."</a></th></tr>";
}

$endreq = "WHERE `fk_session` = '".$row_sess['id']."' ";
if(is_numeric($_POST['id']))
{
  $endreq .= "AND `id` = '".$_POST['id']."'";
}
elseif($_GET["playlast"]=="1")
{
  $endreq .= "ORDER BY id DESC";
}
else {
  $endreq .= "ORDER BY RAND()";
}

$req="SELECT * FROM `playlist` ".$endreq." LIMIT 1";

$res = mysqli_query($con, $req);
$row = mysqli_fetch_assoc($res);

$req_l="SELECT * FROM `playlist` WHERE `fk_session` = '".$row_sess['id']."' ORDER BY `id` DESC";

$res_l = mysqli_query($con, $req_l);
$str_l ="";
$k=0;
while($row_l = mysqli_fetch_assoc($res_l))
{
  $k++;
  $duree_m = floor($row_l['duree']/60);
  $duree_s = $row_l['duree'] - ($duree_m*60);
  $titre = substr($row_l['title'], 0, 20);
  $str_list .= "<tr><td style='text-align:center' >
  <form target='self' method='POST' action='index_play.php?session=".$_GET['session']."&adm=".$_GET['adm']."'>
      <input type='submit' data-icon='carat-r' style='height:80%' value='".$titre." | ".$duree_m.":".$duree_s."'>
      <input type='hidden' name='id' value='".$row_l['id']."'>
  </form></td>";
  if($_GET['adm']=="1"){
  $str_list .= "<td style='text-align:center'><a class='ui-btn ui-shadow ui-corner-all ui-icon-delete ui-btn-icon-notext ui-btn-b' href='tr_del_playlist.php?id=".$row_l['id']."' target='self'>".$row_l['id']."</a></td>";
  }
  $str_list .= "</tr>";
}
}
else {

}
 ?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
        "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">

<head>

  <script type="text/javascript">
        function RedirectionJavascript(){
          document.location.href="./index_play.php?session=<?=$_GET['session']?>";
        }
     </script>
   <meta name="viewport" content="width=device-width, initial-scale=1">
     <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Open+Sans:300,400,700">
   <link rel="stylesheet" href="./jquery/css/themes/default/jquery.mobile-1.4.5.min.css">
   <link rel="stylesheet" href="./jquery/_assets/css/jqm-demos.css">
   <script src="./jquery/js/jquery.js"></script>
   <script src="./jquery/_assets/js/index.js"></script>
   <script src="./jquery/js/jquery.mobile-1.4.5.min.js"></script>
   <style>



   </style>
  </head>
  <?php if($k>0){ ?>
  <body onLoad="setTimeout('RedirectionJavascript()', <?=$row['duree']?>000)" >
  <?php } ?>
  <?php if(!empty($str_list)){
    ?>
  <iframe id="ytplayer" type="text/html" width="100%" height="700px"
    src="https://www.youtube.com/embed/<?=$row['yt_code']?>?autoplay=1&origin=http://example.com"
    frameborder="1"></iframe>
  <?php }?>
<div style="position:fixed;bottom:15px;right:15px;"><a href="./index_play.php?session=<?=$_GET['session']?>&adm=<?=$_GET['adm']?>" target='_self' class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-refresh ui-btn-icon-left ui-btn" data-transition="pop">&nbsp;</a></div>

</body>
</html>
