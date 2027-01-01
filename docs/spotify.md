# Import Spotify

L’import lit la playlist, cherche chaque titre sur YouTube Music et ajoute la vidéo la plus ressemblante (titre, artiste, durée) à la fin de la playlist. Aucun son n’est téléchargé. Il ne demande ni compte ni clé Spotify, et consomme environ une unité de quota YouTube pour 4 titres.

- La playlist Spotify doit être publique. Spotify n’en montre que les 100 premiers titres ; les suivants ne sont pas importés.
- Pendant l’import, la page affiche la progression, les titres en cours de recherche et, pour chaque titre traité, la vidéo YouTube retenue.
- Les titres introuvables sont gardés sous la playlist, visibles de son propriétaire seulement. « Réessayer les introuvables » les cherche de nouveau, au cas où ils seraient arrivés sur YouTube. « Chercher » ouvre la recherche YouTube sur un titre : la vidéo ajoutée le remplace. « Retirer » l’oublie.
- Un import interrompu reprend où il en était, avec « Réessayer », ou « Reprendre l’import » sous la playlist, même depuis un autre appareil.
- Une vidéo déjà présente n’est pas ajoutée une seconde fois.
- La correspondance est automatique : une autre version du morceau peut parfois être choisie.
- Les pages lues (`open.spotify.com/embed` et la recherche de YouTube Music) ne sont pas des API officielles. Si l’une d’elles change, l’import peut cesser de fonctionner : le code à adapter est dans `spotify.php`.
