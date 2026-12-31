<?php
// test de modif

include("./connect_inc.php");

if(!empty($_GET['session']))
{
  $endreq_session = "`hash` = '".$_GET['session']."'";
}
else {
  $endreq_session = "`id` = '1'";
}
// choix de session
$req_sess="SELECT * FROM `sessions` WHERE ".$endreq_session." LIMIT 1";

$res_sess = mysqli_query($con, $req_sess);
$row_sess = mysqli_fetch_assoc($res_sess);

$req_sess_list="SELECT * FROM `sessions`";

$res_sess_list = mysqli_query($con, $req_sess_list);
while($row_sess_list = mysqli_fetch_assoc($res_sess_list))
{
  $list_playlists .= "<tr><th><a href='./index.php?session=".$row_sess_list['hash']."'>".$row_sess_list['nom']."</a></th><th>&nbsp;</th><th><a class='ui-btn ui-shadow ui-corner-all ui-icon-delete ui-btn-icon-notext ui-btn-b ui-btn-inline' href='tr_del_session.php?id=".$row_sess_list['id']."' target='blank'>".$row_sess_list['id']."</a></th></tr>";
}

$endreq = "WHERE `fk_session` = '".$row_sess['id']."' ";
if(is_numeric($_GET['id']))
{
  $endreq .= "AND `id` = '".$_GET['id']."'";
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
while($row_l = mysqli_fetch_assoc($res_l))
{
  $duree_m = floor($row_l['duree']/60);
  $duree_s = $row_l['duree'] - ($duree_m*60);

  $str_list .= "<tr><th><a class='ui-btn ui-shadow ui-corner-all ui-icon-carat-r ui-btn-icon-notext ui-btn-b ui-btn-inline' href='index.php?id=".$row_l['id']."&session=".$_GET['session']."' target='blank'>".$row_l['id']."</a></th><th><a href='index.php?id=".$row_l['id']."&session=".$_GET['session']."' target='blank'>".$row_l['title']."</a></th><th>".$duree_m."'".$duree_s."</th><th><a class='ui-btn ui-shadow ui-corner-all ui-icon-delete ui-btn-icon-notext ui-btn-b ui-btn-inline' href='tr_del_playlist.php?id=".$row_l['id']."' target='blank'>".$row_l['id']."</a></th></tr>";
}
 ?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
        "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">

<head>
  <script type="text/javascript">
        function RedirectionJavascript(){
          document.location.href="./index.php?session=<?=$_GET['session']?>";
        }
     </script>
   <meta name="viewport" content="width=device-width, initial-scale=1">
     <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Open+Sans:300,400,700">
   <link rel="stylesheet" href="./jquery/css/themes/default/jquery.mobile-1.4.5.min.css">
   <link rel="stylesheet" href="./jquery/_assets/css/jqm-demos.css">
   <script src="./jquery/js/jquery.js"></script>
   <script src="./jquery/_assets/js/index.js"></script>
   <script src="./jquery/js/jquery.mobile-1.4.5.min.js"></script>
  </head>
  <body onLoad="setTimeout('RedirectionJavascript()', <?=$row['duree']?>000)">
  <?php if(!empty($str_list)){
    ?>
  <iframe id="ytplayer" type="text/html" width="100%" height="350"
    src="https://www.youtube.com/embed/<?=$row['yt_code']?>?autoplay=1&origin=http://example.com"
    frameborder="1"></iframe>
  <?php }?>
&nbsp;&nbsp;<a href="./index.php?session=<?=$_GET['session']?>" target='blank' class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-refresh ui-btn-icon-left ui-btn-b" data-transition="pop"> UNE AUTRE</a>
    <a href="#popup_titres" data-rel="popup" data-position-to="window" class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-plus ui-btn-icon-left ui-btn-a" data-transition="pop">Ajouter un titre</a>
    <div data-role="popup" id="popup_titres" data-theme="a" class="ui-corner-all">

            <div style="padding:10px 20px;">
                <h3>Entrer un nouveau lien</h3>
                <form target='blank' action="./play_tr.php" method="POST">
                 <input class="in" type="text" name="url" placeholder="https://www.youtube.com/watch?v=IwOfCgkyEj0">
                 <input class="in" type="hidden" name="session" value="<?=$_GET['session']?>">
                 <input class="in" type="text" name="title" placeholder="title"><br/>
                 <input class="ui-btn ui-corner-all ui-shadow ui-btn-b ui-btn-icon-left ui-icon-check" type="submit" value="GO">
              </form>
            </div>


    </div>

    <a href="#popup_session" data-rel="popup" data-position-to="window" class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-bullets ui-btn-icon-left ui-btn-a" data-transition="pop">Créer une playlist</a>
    <div data-role="popup" id="popup_session" data-theme="a" class="ui-corner-all">

            <div style="padding:10px 20px;">
                <h3>Créer une nouvelle playlist</h3>
                <form target='blank' action="./tr_session.php" method="POST">
                 <input class="in" type="text" name="nom" placeholder="le nom de la session">
                 <input class="ui-btn ui-corner-all ui-shadow ui-btn-b ui-btn-icon-left ui-icon-check" type="submit" value="GO">
              </form>
            </div>


    </div>


    <a href="#popup_session_list" data-rel="popup" data-position-to="window" class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-bullets ui-btn-icon-left ui-btn-a" data-transition="pop">Playlists</a>
    <div data-role="popup" id="popup_session_list" data-theme="a" class="ui-corner-all">

            <div style="padding:10px 20px;">
              <ul>
                  <table id="table-custom-3" class="ui-body-d ui-shadow table-stripe ui-responsive" data-column-btn-theme="b" width="100%" >
                <?=$list_playlists?>
                </table>
              </ul>
            </div>


    </div>

      <table id="table-custom-2" class="ui-body-d ui-shadow table-stripe ui-responsive" data-column-btn-theme="b" width="100%" >
          <?=$str_list?>


</body>
</html>
