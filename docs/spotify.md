# Import Spotify

L’import lit la playlist, cherche chaque titre sur YouTube Music et ajoute la vidéo la plus ressemblante (titre, artiste, durée) à la fin de la playlist. Aucun son n’est téléchargé. Il ne demande ni compte ni clé Spotify, et consomme environ une unité de quota YouTube pour 4 titres.

- La playlist Spotify doit être publique. Spotify n’en montre que les 100 premiers titres ; les suivants ne sont pas importés.
- Les titres introuvables sont listés à la fin. Une vidéo déjà présente n’est pas ajoutée une seconde fois : un import interrompu peut donc être relancé.
- La correspondance est automatique : une autre version du morceau peut parfois être choisie.
- Les pages lues (`open.spotify.com/embed` et la recherche de YouTube Music) ne sont pas des API officielles. Si l’une d’elles change, l’import peut cesser de fonctionner : le code à adapter est dans `spotify.php`.
