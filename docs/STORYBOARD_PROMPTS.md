# AUTOVISION — Storyboard et prompts de génération vidéo

> Référence : `CAHIER_DES_CHARGES.md` §8. Ce document sert à **produire** la vidéo hero de 10 secondes avec un générateur IA (Kling, Veo, Runway, Seedance, Sora…) puis à l'**intégrer** dans la homepage (GSAP, Three.js en option).
>
> Les descriptions sont en français, les **prompts en anglais** (les générateurs répondent mieux en anglais). Chaque bloc de code se copie tel quel.

## 0. Règles de production

| Règle | Pourquoi |
|---|---|
| **Aucun logo, aucun texte dans la vidéo** | Les générateurs déforment les lettres. Le vrai logo AUTOVISION (SVG) est posé **par-dessus la vidéo en HTML** et animé avec GSAP : net, accessible, modifiable sans régénérer la vidéo |
| **Voitures au design original, sans badge** | Les références Porsche, AMG ou BMW donnent l'**ambiance**, pas les modèles : pas de marque ni de design reconnaissable, pas de plaque lisible |
| **Aucun personnage** | Évite les visages déformés et les droits à l'image |
| **Sans son** | La homepage lance la vidéo en autoplay muet ; toute piste audio est supprimée à l'export |
| **Boucle parfaite** | La vidéo part du noir et finit dans le noir, pour qu'on ne voie pas la reprise |
| **Deux formats** | 16:9 pour le bureau, **9:16 pour le mobile** (générer chaque plan dans les deux formats plutôt que recadrer) |
| **Zone réservée au logo** | Le plan final laisse une zone sombre et vide (centre en 16:9, tiers supérieur en 9:16) |

## 1. Bloc de style commun

À coller **à la fin de chaque prompt** (image et vidéo) pour que les cinq plans aient la même lumière, le même étalonnage et la même texture.

```text
STYLE: cinematic premium automotive commercial, dark luxury aesthetic, deep black environment, graphite and brushed-silver tones, crisp white key lights, a single saturated red accent light, photorealistic car paint with true-to-life reflections, glossy wet black floor, light atmospheric haze catching the light beams, anamorphic lens look, shallow depth of field, subtle film grain, high-contrast low-key lighting, color grade with deep blacks, neutral cool highlights and red as the only saturated color, 24 fps motion, no text, no logos.
```

### Prompt négatif commun

Pour les outils qui ont un champ « negative prompt ». Pour les autres, ajouter `Avoid: …` en fin de prompt.

```text
text, letters, numbers, logo, brand badge, emblem, readable license plate, watermark, subtitles, people, driver, hands, face, distorted wheels, wobbling rims, warped or melting body panels, extra wheels, asymmetrical headlights, flickering lights, jitter, morphing, cartoon, toy-like, plastic CGI look, oversaturated colors, daylight, blue sky, sunset, cluttered background, lens dirt
```

### Les voitures (à garder identiques d'un plan à l'autre)

| Code | Description à réutiliser dans les prompts |
|---|---|
| **CAR A** | `a sleek black grand-touring coupe, long hood, fastback roofline, frameless windows, slim full-width LED light bar, unbadged original design` |
| **CAR B** | `a low red mid-engine sports car, deep candy-red metallic paint, sharp aerodynamic side intakes, black 20-inch forged wheels with red brake calipers, unbadged original design` |
| **CAR C** | `a large premium SUV in dark graphite metallic, upright grille shape without any logo, thin split LED headlights, 22-inch dark alloy wheels, unbadged original design` |

Le plan 4 (gros plans) reprend des détails de ces trois voitures, et le plan 5 les réunit avec trois autres modèles. C'est ce qui donne l'impression d'une seule histoire.

## 2. Découpage (10 s, 24 images/s = 240 images)

| Plan | Temps | Images | Contenu | Transition vers le suivant |
|---|---|---|---|---|
| 1 | 00:00 – 00:02 | 0 – 47 | CAR A sort de l'obscurité | Les phares s'allument : flash blanc (2 images), coupe |
| 2 | 00:02 – 00:04 | 48 – 95 | CAR B traverse un tunnel de LED | Traînée lumineuse (whip), coupe |
| 3 | 00:04 – 00:06 | 96 – 143 | CAR C avance vers la caméra | **Raccord** : le phare qui grossit devient le gros plan du phare |
| 4 | 00:06 – 00:08 | 144 – 191 | 3 gros plans de 16 images : phare, jante, carrosserie | Un reflet glisse sur la carrosserie et éclaire le studio (fondu de 6 images) |
| 5 | 00:08 – 00:10 | 192 – 239 | La collection dans un studio sombre ; zone vide pour le logo | Fondu au noir sur les 12 dernières images, d'où la boucle |

## 3. Planche storyboard (une image de référence)

Pour visualiser la séquence entière avant de générer les plans. Les timecodes seront ajoutés à la main : ne pas demander de texte à l'outil.

```text
A cinematic storyboard board with five 16:9 frames arranged left to right on a matte charcoal background, thin white borders, no text. Frame 1: a black grand-touring coupe barely emerging from total darkness, outlined only by a thin red rim light. Frame 2: a red mid-engine sports car speeding through a tunnel lined with white LED strips, light streaks. Frame 3: a graphite premium SUV driving straight toward a low camera on wet asphalt at night, headlights on. Frame 4: three stacked extreme close-ups of a LED headlight, a dark forged wheel with a red brake caliper, and light gliding along a body crease. Frame 5: six premium cars arranged in an arc in a dark studio on a glossy black floor under overhead linear softboxes, empty dark space above the center. Consistent dark luxury automotive commercial look, red and white lighting only.
```

## 4. Prompts par plan

Méthode conseillée pour chaque plan :

1. Générer d'abord l'**image clé** (Midjourney, Flux, Imagen, GPT Image…) en 16:9, puis en 9:16.
2. L'utiliser comme **première image** dans le générateur vidéo (image-to-video). Si l'outil accepte aussi une image de fin, fournir l'image de fin indiquée.
3. Générer en 5 s (durée minimale courante) avec 3 ou 4 variantes, garder la meilleure, puis **couper au montage** à la durée du découpage.

---

### Plan 1 — La voiture noire sort de l'obscurité (00:00 – 00:02)

**Intention** : le silence avant la puissance. On devine une forme avant de la voir.

**Image clé de début**

```text
Near-total darkness. CAR A seen from a low three-quarter front angle, only its silhouette revealed by a razor-thin red rim light tracing the roofline and the front fender, faint haze, glossy black floor with a barely visible reflection, 90 percent of the frame is black. Headlights off.
[+ STYLE]
```

**Image clé de fin** (si l'outil la demande)

```text
The same CAR A, same angle, now half revealed: a slow white light sweep has uncovered the hood and the side surfacing, the red rim light still outlines the roof, the slim full-width LED light bar has just switched on in cold white, small bloom around the lights, haze glowing.
[+ STYLE]
```

**Prompt vidéo**

```text
CAR A sits motionless in a pitch-black space. The camera performs a very slow push-in from a low three-quarter front angle. A thin red rim light traces the roofline, then a soft white light sweeps slowly from rear to front across the bodywork, revealing the curves of the hood and fenders with liquid reflections. At the very end, the slim full-width LED headlights switch on in cold white with a gentle bloom. Smooth, controlled, weighty motion. Only light moves; the car stays still.
[+ STYLE]
```

**Version mobile 9:16** : voiture dans le tiers inférieur, cadrée de trois quarts avant. Le haut du cadre reste noir.

---

### Plan 2 — La sportive rouge dans le tunnel (00:02 – 00:04)

**Intention** : la vitesse. La lumière défile, la voiture reste nette.

**Image clé**

```text
CAR B driving fast through a long modern tunnel lined with continuous white LED strips on the ceiling and walls, camera tracking alongside at wheel height, the car razor-sharp while the tunnel lights stretch into motion-blurred streaks, white light lines reflecting and sliding across the candy-red paint, dark concrete, faint haze.
[+ STYLE]
```

**Prompt vidéo**

```text
Tracking shot: the camera travels alongside CAR B at wheel height as it speeds through a long tunnel lined with white LED strips. The car stays perfectly sharp and stable in frame while the tunnel lights streak past in long motion-blurred lines. Reflections of the light strips slide rhythmically across the red bodywork and the black wheels spin with realistic motion blur and red brake calipers visible. Toward the end, the camera accelerates slightly and the light streaks intensify into a white blur, ready for a cut.
[+ STYLE]
```

**Version mobile 9:16** : perspective du tunnel en hauteur, la voiture entre par le bas du cadre et monte vers le point de fuite.

---

### Plan 3 — Le SUV s'approche de la caméra (00:04 – 00:06)

**Intention** : la présence. Le SUV avance, calme et dominant.

**Image clé**

```text
CAR C driving slowly straight toward a camera placed at ground level on wet black asphalt at night, thin split LED headlights on, puddles reflecting the white lights and a red accent light from behind, fine mist, the SUV centered and imposing.
[+ STYLE]
```

**Image clé de fin**

```text
Extreme close framing: the front of CAR C now fills the frame, one thin split LED headlight dominates the right half of the image, sharp and glowing, raindrops on the lens edge softly out of focus.
[+ STYLE]
```

**Prompt vidéo**

```text
Low ground-level static camera on wet black asphalt at night. CAR C drives slowly and steadily straight toward the lens, headlights on, wheels turning realistically, reflections of the lights stretching across the wet ground. The SUV grows in the frame until its front fills the screen and one LED headlight ends up dominating the image. Subtle mist, a red accent light glowing behind the vehicle. Calm, powerful, no camera shake.
[+ STYLE]
```

**Version mobile 9:16** : SUV centré de face, il finit par remplir toute la hauteur.

---

### Plan 4 — Les détails (00:06 – 00:08)

Trois micro-plans de 16 images (environ 0,67 s) chacun, enchaînés en coupes franches. Générer **chaque gros plan séparément**.

**4a — Phare (début du raccord avec le plan 3)**

```text
Extreme macro shot of the thin split LED headlight of CAR C. The internal projector lens and LED elements light up in sequence from inner to outer in cold white, a delicate light ripple runs across the lens, the dark graphite paint around it reflects a red accent glow. Very slow lateral slide of the camera.
[+ STYLE]
```

**4b — Jante et étrier**

```text
Extreme close-up of a black 20-inch forged wheel of CAR B with a red brake caliper, the wheel rotating slowly and smoothly, a white light streak glides across the spokes, fine dust particles drifting in a light beam, crisp metallic texture, red caliper as the only saturated element.
[+ STYLE]
```

**4c — Carrosserie**

```text
Macro shot of the black bodywork of CAR A: a single sharp white light line glides slowly along a body crease and the shoulder line, revealing a flawless deep gloss finish with perfect reflections, then the light continues out of the frame.
[+ STYLE]
```

**Version mobile 9:16** : les gros plans s'y prêtent naturellement. Garder le sujet au centre.

---

### Plan 5 — La collection dans le studio (00:08 – 00:10)

**Intention** : la promesse de la plateforme. Tous les véhicules, un seul lieu. C'est ici que le logo apparaît (en HTML).

**Image clé**

```text
A dark minimalist automotive studio. Six premium cars arranged in a wide gentle arc on a glossy black floor: CAR A in the center, CAR B and CAR C on either side, plus a silver executive sedan, a white compact hatchback and a graphite estate car, all unbadged original designs. Overhead linear white softboxes, a thin red accent line of light on the floor in front of the cars, perfect floor reflections, soft haze. The upper-center area of the frame is an empty dark space.
[+ STYLE]
```

**Prompt vidéo**

```text
Slow cinematic crane-up and pull-back in a dark minimalist studio. Overhead linear white softboxes switch on one by one from left to right, progressively revealing six premium cars arranged in a gentle arc on a glossy black floor, with perfect mirror reflections. A thin red light line glows on the floor in front of the cars. The cars stay perfectly still; only the light and the camera move. The upper-center area of the frame remains an empty, dark, uncluttered space. In the last half-second the lights dim slowly toward black.
[+ STYLE]
```

**Version mobile 9:16** : voitures dans la moitié inférieure, en arc plus serré. Le **tiers supérieur reste vide** pour le logo et la recherche.

## 5. Variante en un seul prompt (10 s)

Pour un outil qui génère 10 s multi-plans d'un coup. Le résultat est moins maîtrisable que la méthode plan par plan.

```text
A 10-second premium automotive commercial in five shots, no text and no logos. 0-2s: a sleek black unbadged grand-touring coupe slowly emerges from total darkness, revealed by a thin red rim light and a white light sweep, its full-width LED headlights switch on. 2-4s: a candy-red unbadged mid-engine sports car speeds through a tunnel of white LED strips, tracking shot at wheel height, light streaks in motion blur. 4-6s: a dark graphite unbadged premium SUV drives slowly toward a low ground-level camera on wet asphalt at night until its headlight fills the frame. 6-8s: three quick macro shots, an LED headlight lighting up, a forged black wheel with a red caliper rotating, a white light line gliding along glossy black bodywork. 8-10s: six premium cars in an arc in a dark studio on a glossy black floor, overhead softboxes switching on one by one, slow crane-up, empty dark space above the center, fade toward black.
[+ STYLE]
```

## 6. Montage et export

### 6.1 Montage

- Timeline de 24 i/s, 240 images, découpage du §2.
- Couper chaque plan au meilleur moment du clip généré (souvent au milieu, là où le mouvement est le plus stable).
- Étalonnage commun : noirs profonds, rouge comme seule couleur saturée.
- **Ne pas incruster le logo** dans le master : il est posé par la homepage.
- Vérifier la boucle : mettre la dernière image à côté de la première. Les deux doivent être noires.

### 6.2 Fichiers à livrer

| Fichier | Format | Cible |
|---|---|---|
| `hero-desktop.mp4` | H.264, 1920×1080, 24 i/s, **sans audio** | ≤ 6 Mo |
| `hero-mobile.mp4` | H.264, 720×1280 (9:16), **sans audio** | ≤ 3 Mo |
| `hero-desktop.webm` | VP9 ou AV1 (optionnel) | plus léger que le MP4 |
| `hero-poster.jpg` | Image du plan 5 sans logo, 1920×1080 | ≤ 250 Ko |
| `hero-poster-mobile.jpg` | Image du plan 5 en 9:16 | ≤ 150 Ko |
| `logo.svg` | **Vrai** logo AUTOVISION, vectoriel | — |

Emplacement dans le projet : `public/media/hero/` (fichiers lourds servis tels quels, hors AssetMapper).

### 6.3 Commandes ffmpeg

À adapter aux noms de fichiers du montage. `-an` supprime l'audio ; `+faststart` permet de lancer la lecture avant la fin du téléchargement.

```powershell
ffmpeg -i master-16x9.mov -an -c:v libx264 -preset slow -crf 23 -pix_fmt yuv420p -profile:v high -r 24 -movflags +faststart -vf "scale=1920:-2" public/media/hero/hero-desktop.mp4
```

```powershell
ffmpeg -i master-9x16.mov -an -c:v libx264 -preset slow -crf 26 -pix_fmt yuv420p -profile:v high -r 24 -movflags +faststart -vf "scale=720:-2" public/media/hero/hero-mobile.mp4
```

```powershell
ffmpeg -i master-16x9.mov -an -c:v libvpx-vp9 -b:v 0 -crf 34 -row-mt 1 -vf "scale=1920:-2" public/media/hero/hero-desktop.webm
```

```powershell
ffmpeg -ss 8.9 -i public/media/hero/hero-desktop.mp4 -frames:v 1 -q:v 3 public/media/hero/hero-poster.jpg
```

Si la vidéo doit un jour **défiler au scroll** (ScrollTrigger qui pilote `currentTime`), réencoder avec des images clés rapprochées (`-g 6`), sinon le défilement saccade.

## 7. Chorégraphie de la homepage (implémentée le 22/11/2026)

**Décision du 22/11/2026 : le film ne se lance pas tout seul, c'est le scroll qui le fait avancer.** Le hero est épinglé pendant 3 hauteurs d'écran ; la position du scroll choisit l'image du film affichée et déclenche les textes. Le film couvre 9 s (217 images) : la fin de la vidéo, où le studio s'éteint, est coupée pour que le scroll se termine sur le studio éclairé.

| Temps du film | Progression du scroll | Plan | Interface |
|---|---|---|---|
| 0 – 0,3 s | 0 – 3 % | 1 | « Faites défiler pour explorer » ; repère 01 actif |
| 2,2 s | 24 % | 2 | « DÉCOUVREZ. » monte, puis sort vers le haut à 3,6 s |
| 4,2 s | 47 % | 3 | « COMPAREZ. » |
| 6,2 s | 69 % | 4 | « CHOISISSEZ. » |
| 7,9 s | 88 % | 5 | Le titre « Trouvez votre prochaine voiture. » monte mot par mot |
| 8,3 s | 92 % | 5 | Surtitre et texte d'accroche ; sur mobile et tablette, le panneau de recherche arrive aussi |

Le logo n'apparaît pas encore : il sera ajouté à la fin du film quand le vrai fichier SVG sera livré. En attendant, le nom AUTOVISION est écrit en texte dans l'en-tête.

Principes d'implémentation (`assets/home/hero.js`, `frame-sequence.js`) :

- **Une seule timeline GSAP scrubée** par ScrollTrigger, dont les positions sont en secondes de film : les textes restent calés sur l'image quel que soit le rythme du scroll.
- **Repères 01 à 05 et barre rouge** : ils indiquent l'étape en cours ; un clic sur un repère fait défiler jusqu'à son plan.
- **Chargement** : les images arrivent du grossier au fin (une sur 24, puis une sur 8, 4, 2, puis toutes) ; tant qu'une image manque, la plus proche chargée est affichée.
- **Repli** : sans JavaScript, avec mouvement réduit ou économiseur de données, le hero est l'image fixe du plan final avec tous les textes.
- **Three.js en option** : poussière lumineuse qui suit légèrement la souris, sur ordinateur seulement.
- **Mobile** : même séquence 16:9, recadrée au centre. Une version 9:16 reste à produire (§9.2).

## 8. Checklist avant validation des rushs

- [ ] Aucune lettre, aucun badge, aucune plaque lisible dans aucun plan.
- [ ] Les roues tournent sans se déformer ; carrosseries et phares restent symétriques.
- [ ] CAR A, CAR B et CAR C sont reconnaissables d'un plan à l'autre (couleur, phares, jantes).
- [ ] Rouge et blanc sont les seules lumières.
- [ ] Le plan 5 a une zone vide pour le logo, en 16:9 comme en 9:16.
- [ ] La vidéo commence et finit dans le noir (boucle invisible).
- [ ] Fichiers exportés sans audio et sous les poids cibles.

## 9. Version de travail du 22/11/2026

Source : vidéo générée avec Gemini (1280×720, 24 i/s, 240 images, avec piste audio). Elle respecte bien le découpage du §2 et l'ambiance demandée.

### 9.1 Fichiers préparés (développement uniquement)

Utilisés par le hero :

| Fichier | Contenu | Poids |
|---|---|---|
| `public/media/hero/frames/frame-0001.webp` à `frame-0217.webp` | Les 217 premières images de la vidéo source, WebP qualité 70 | 4,4 Mo au total |
| `public/media/hero/hero-start.webp` | Image 1 : affichée pendant le chargement | 3 Ko |
| `public/media/hero/hero-poster.webp` / `.jpg` | Image 217 (studio éclairé) : version fixe | 24 Ko / 45 Ko |

Préparés avant le passage au scroll, conservés mais **plus utilisés** : `hero-desktop.mp4` et `hero-desktop.webm` (sans audio, fondu au noir final pour la boucle), `hero-start.jpg`.

Commandes pour régénérer la séquence à partir d'une nouvelle vidéo (dans `public/media/hero/`) :

```powershell
ffmpeg -i source.mp4 -an -frames:v 217 -c:v libwebp -quality 70 frames/frame-%04d.webp
```

```powershell
ffmpeg -i frames/frame-0217.webp -q:v 4 hero-poster.jpg
```

```powershell
ffmpeg -i frames/frame-0217.webp -c:v libwebp -quality 78 hero-poster.webp
```

Le nombre d'images (217) et la durée du film (`FILM_SECONDS = 9` dans `assets/home/hero.js`) doivent rester cohérents : 217 images à 24 i/s = 9 s. Tous ces fichiers sont **exclus de git** (`.gitignore`) pour ne jamais partir en ligne par accident.

### 9.2 À régénérer avant toute publication

| Plan | Problème constaté | Consigne pour la régénération |
|---|---|---|
| 2 (tunnel) | La sportive rouge reprend le design d'un modèle réel existant | Insister sur une silhouette originale ; décrire des formes précises (phares, prises d'air) plutôt qu'un type de voiture |
| 4b (jante) | Un emblème (chevron dans un cercle) au centre de la jante | Ajouter `plain smooth center cap with no emblem` |
| 5 (studio) | Plusieurs modèles réels reconnaissables, dont une étoile de marque sur une calandre et des calandres caractéristiques d'un constructeur | Ajouter `plain grilles with simple horizontal slats, no emblems, no lettering, original designs`. **Le poster actuel vient de ce plan : il doit être remplacé lui aussi** |
| 3 (SUV) | À vérifier : ressemblance forte avec un modèle existant | Regarder le plan en plein écran avant validation |
| Tous | Pas de version 9:16 (le recadrage ne marche pas : la ligne de voitures du studio serait coupée) | Générer une version verticale de chaque plan (§4) |

Ne jamais écrire de nom de marque dans un prompt, même dans le prompt négatif : cela pousse le générateur vers la marque. Décrire uniquement les formes souhaitées.

## 10. Maquette Google Stitch (22/11/2026)

Deux exports reçus (ordinateur et mobile), avec le même `DESIGN.md`. La page d'accueil en reprend la structure, la palette et les composants ; le code a été **réécrit** dans le projet (ADR-018 de `ARCHITECTURE.md`).

| Repris | Adapté ou écarté | Pourquoi |
|---|---|---|
| Sections, ordre, cartes d'annonces, tuiles de carrosserie, manifeste, section vendeurs, bandeau concessionnaires, pied de page, barre mobile | Diaporama automatique du hero (toutes les 6 s) | Remplacé par le film piloté par le scroll (§7) |
| Palette de `DESIGN.md` (identique à la nôtre) | Couleurs « tertiaires » bleues de la configuration Tailwind | Contraires à la règle « pas de bleu » |
| Rayons 12 px (cartes), 8 px (champs), boutons en pilule | Tailwind par CDN, Google Fonts, police d'icônes Material Symbols | Ressources externes : remplacées par notre CSS, Archivo auto-hébergée et des SVG locaux (MDI) |
| Six photos d'annonces (copiées en local, 960 px) | Titres des annonces d'exemple | Ils ne correspondaient pas aux photos ; renommés d'après les véhicules visibles |
| | Avatar d'utilisateur connecté | Il n'y a pas encore de comptes |
| | Logo « AUTO » rouge + « VISION » blanc | Pas de faux logo : nom en texte d'une seule couleur en attendant le vrai |

Affirmations de la maquette **retirées**, faute de données réelles : « Vendez en moyenne en 11 jours », « 250 000 acheteurs actifs », « vérifiée sous 2 heures », « 100 % annonces inspectées », « contrôle technique visuel », « sans commission », « annonce gratuite », « messagerie chiffrée », « premier réseau », « Réseau National Certifié », « Estimation Argus » (marque déposée), « Reprise professionnelle », et les compteurs (« 412 annonces », « 1 420 véhicules »). Elles pourront revenir dès qu'elles seront vraies et confirmées par le porteur du projet.
