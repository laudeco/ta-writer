# AGIR : insérer les éléments d'un TA dans une page Confluence

Vérifié sur l'instance `espace.agir.orange.com`, espace `CFDITS`, avec un PAT (`CONFLUENCE_AGIR_PAT`) et des requêtes
hors REST : `editpage.action`, `createpage.action`, `docreatepage.action`, `doeditpage.action`.

## Templates

| Rôle | Id | État |
|---|---|---|
| Epic (`<epic> - TS - E1 : WeCare`) | 3398621794 | lisible en Bearer (storage 14 205 car.) |
| TS (`<prefix> : TS3 - CsiTicketManager`) | 3399544715 | lisible en Bearer, création/mise à jour vérifiées (spike) |
| Sub-Task (« AN TBL Template > Sub-Task ») | **3304849414 non vérifié** (choisi par l'utilisateur) | `editpage` et `viewpage` renvoient **404** avec ce PAT, y compris sous les clés d'espace ANTBL, AN, TBL |

Le template sous-tâche documenté (`skills/technical-analysis-agir-writer/references/confluence-storage.md`) n'est pas
lisible avec le PAT : il est probablement dans l'espace « AN TBL », qui n'est pas accessible à ce compte, ou il a été
supprimé. Les sous-tâches réelles de l'espace CFDITS (ex. 3478714035, 3528511510) ne sont pas des templates, mais
elles montrent le rendu attendu et peuvent servir de modèle.

## Format d'écriture

Le formulaire de l'éditeur (`wysiwygContent`) accepte le format **éditeur**, celui que renvoie `editpage.action` et
que l'instance relit. Le storage `ac:structured-macro` produit par `ta_to_storage.py` n'a pas été testé dans ce champ :
ne pas le supposer sans spike.

Chaque élément est écrit en format éditeur, ce que fait `App\Publication\Agir\EditorFormat` :

| Élément du TA | Insertion (format éditeur) | Méthode |
|---|---|---|
| Panneau What / Why / Where / How | `<table class="wysiwyg-macro" data-macro-name="panel" data-macro-parameters="borderColor=…\|title=…\|titleBGColor=…\|titleColor=white" data-macro-body-type="RICH_TEXT"><tr><td class="wysiwyg-macro-body">…</td></tr></table>` | `EditorFormat::panel` |
| Couleurs | darkgreen (Check/What), darkorange (Why), darkblue (Where/How) | constantes |
| Code (mermaid source, SQL, JSON) | `data-macro-name="code"`, `data-macro-body-type="PLAIN_TEXT"`, `<pre>` échappé | `EditorFormat::code` |
| Avertissement (`>` du TA) | `data-macro-name="warning"`, corps RICH_TEXT | `EditorFormat::warning` |
| Jira issue | `<p><img class="editor-inline-macro" src="/plugins/servlet/confluence/placeholder/macro?definition=BASE64('{jira:key=KEY}')&amp;locale=en_GB" data-macro-name="jira" data-macro-parameters="key=KEY\|server=JIRA for Orange\|serverId=1f6f788c-…" /></p>` | `EditorFormat::jira` |
| Statut de page | même principe, definition = BASE64('{pagestatus}'), sans paramètres | `EditorFormat::pageStatus` |
| Lien vers une page | `<a class="confluence-link" href="/spaces/CFDITS/pages/ID/Titre+avec+plus" data-linked-resource-id="ID" data-linked-resource-type="page" data-linked-resource-default-alias="Titre" data-base-url="…">Titre</a>`. **Sans les `data-linked-resource-*`, l'instance réécrit le lien vers la page en cours d'édition** (constaté en test). | `EditorFormat::pageLink` |
| Tableau SQL (IF/THEN, Key/Value, …) | `<table class="wrapped confluenceTable"><tbody>` avec `<th class="confluenceTh">` puis `<td class="confluenceTd">` | `EditorFormat::table` |
| Ligne de détail (Name, Context, Point…) | `<tr><th class="confluenceTh">Libellé</th><td class="confluenceTd">…</td></tr>` | `EditorFormat::row` |
| Image (diagramme mermaid) | `<img src="/download/attachments/PAGE/fichier.png?version=1&amp;api=v2" />`, **le fichier doit être attaché à la page** | `EditorFormat::attachedImage` |
| Diagramme PlantUML | `<table class="wysiwyg-macro" data-macro-name="plantuml" data-macro-schema-version="1" aria-label="plantuml macro" data-macro-body-type="PLAIN_TEXT">` avec le source (`@startuml` … `@enduml`) échappé dans `<pre>` : rien à attacher | `EditorFormat::plantuml` |
| Texte | `<p>…</p>`, texte échappé | `EditorFormat::paragraph` |

Règles :
- Un texte est toujours échappé (`&`, `<`, `>`). Le champ `wysiwygContent` est du HTML, pas du texte brut.
- La **définition** d'une macro sans corps (jira, pagestatus) est son markup wiki encodé en base64. Sans elle,
  l'éditeur n'affiche pas la macro.
- Les macros à corps (panel, code, warning) n'ont pas de placeholder de définition : le titre de leur en-tête est
  généré par le serveur.
- Une image doit être attachée à la page avant d'être référencée. L'upload d'attachement hors REST
  (`doattachfile.action`) **n'est pas encore testé**.

## Écriture

`App\Publication\Confluence\AgirActionClient` :
- `editorPage($id)` : lit `wysiwygTextarea` et les champs de `editpageform` (GET `editpage.action`).
- `createChild($space, $parentId, $parentTitle, $title, $storage, $labels)` : GET `createpage.action`, puis POST
  `docreatepage.action` avec les champs cachés. Le `pageId` vient de l'en-tête `Location` de la réponse 302.
  Les labels sont envoyés dans le champ `labelsString` (séparés par des espaces).
- `templateOf($ref, $space)` : lit un template (GET `editpagetemplate.action`) : son `wysiwygTextarea` et ses labels
  (champ caché `labelsString`, ex. `andocpbl alphasprintbacklog andoctbl an_tbl_ts` pour le template TS).
- `update($id, $storage, $comment)` : relit les champs de `editpageform`, puis POST `doeditpage.action`.

Un écrit ne suit jamais sa redirection. Un 401 ou 403 lève une erreur de jeton.

## Labels des pages créées depuis un template

Une page créée par le formulaire de création n'hérite pas du template : seul son corps est copié. Les labels du
template sont lus (`templateOf`, champ caché `labelsString`) puis posés après chaque création ou mise à jour par
`addLabels($id, $labels)` : GET puis POST JSON `[{"name","prefix":"global","id"}]` sur
`/rest/ui/1.0/content/{id}/labels`, l'endpoint de la boîte de dialogue des labels de l'éditeur. Constaté : le
formulaire d'édition d'une page n'a pas de champ `labelsString` (un `update` ne pouvait donc rien poser), et rien ne
prouvait que `docreatepage.action` applique celui du formulaire de création. Les labels déjà présents sont conservés.
Non vérifié sur l'instance : le POST lui-même (format relevé dans le JS de l'éditeur, pas de page de test créée).

## Diagrammes : méthode d'export

Le paramètre `app.diagram_export` de `config/services.yaml` choisit comment les diagrammes Mermaid d'un nœud sont
écrits : `image` (PNG attaché, défaut) ou `plantuml` (macro PlantUML, le Mermaid est converti). Ce que la méthode
choisie ne sait pas traiter (type de diagramme ou ligne non convertible) est écrit avec `app.diagram_export_fallback`
(`image`), avec un avertissement dans le résultat.

Ajouter une méthode : une classe qui implémente `App\Publication\Diagram\DiagramExporterInterface` avec
`#[AutoconfigureTag('app.diagram_exporter')]`, puis son `name()` dans `app.diagram_export`. Ajouter un type de
diagramme PlantUML : une classe qui implémente `MermaidToPlantUmlConverterInterface` (taguée automatiquement).
Convertis aujourd'hui : `classDiagram` (stéréotypes libres, `style X fill:` gardé en couleur de fond, styles et liens ignorés), `sequenceDiagram`, `flowchart`/`graph` (boîtes, décisions, bases, sous-graphes, libellés d'arêtes). Le motif d'un repli sur l'image est écrit dans le résultat de la publication.

## Vérifié sur l'instance

Page `<référence projet> - Dependencies` : écrite sous la page racine, à côté des épics, depuis une page blanche (sans template).
Corps = `EditorFormat::table(['Blocker', 'Blocks'], …)` ; chaque cellule est un `EditorFormat::pageLink` quand la page du nœud
existe, sinon du texte échappé (`App\Publication\Agir\DependenciesPage`). Le rendu d'un lien de page **dans une cellule de
tableau** reste à confirmer visuellement (vérifié seulement dans un paragraphe).

Test du 2026-11-30 sur la page de test `3536716608` (sous 3533407796), mise à jour par `AgirActionClient::update`
avec un élément de chaque type. Relecture : panneau What (darkgreen) et Why (darkorange), code SQL échappé,
warning, macro Jira (clé conservée), macro pagestatus, lien vers la page TS 3399544715, tableau d'en-têtes.
Le texte est relu tel qu'écrit. Le seul élément corrigé pendant le test est le lien de page (voir ci-dessus).

## Points ouverts

1. **Template sous-tâche 3304849414** : non accessible avec le PAT (404). À remplacer par un id lisible, ou obtenir
   l'accès à l'espace qui le contient.
2. **Images et pièces jointes** : `doattachfile.action` non testé. Une image ne peut pas être référencée avant
   son upload.
3. **Macro warning/panel après relecture** : vérifié par la présence des paramètres, pas par un rendu visuel.
