Transformation
==============

Le composant permet de transformer des structures de données
grâce à des modèles paramétrés.


Usage
-----

La classe `Processor` fournit le moteur d'application des modèles
aux données d'entrée pour fournir les données de sortie.

Son usage est très simple : une fois le moteur instancié,
la méthode `transform` reçoit en paramètres les données en entrée
et le modèle de données; 
il retourne les données transformées selon le modèle.

```

$transformationProcessor = new Processor();

$b = $transformationProcessor->transform($a, $template);

```

Modèles
-------

Un modèle est un document qui décrit la structure des données attendues en sortie
et les méthodes d'évaluation, principalement par utilisation des données fournies
en entrée.

Il existe deux types de modèles : 
- `object` pour les objets
- `array` pour les tableaux indexés

Le type est fourni dans la propriété `type` du modèle.

Les modèles utilisent deux instructions principales pour accéder aux données d'entrée
et fournir les données de sortie:
- `select` retourne un jeu de résultats sous la forme d'un tableau.
  Les résultats fournis peuvent ensuite être utilisés tels quels ou soumis à un nouveau 
  modèle de transformation. 
- `value` retourne la première valeur trouvée d'après une expression de requête
  ou une valeur constante

### Modèle d'objet
Le modèle de type `object` décrit une structure qui sera retournée sous la forme d'un objet de
classe standard de base `stdClass`.

Il fournit la liste des définitions de propriétés à évaluer avec la structure 
`properties`, qui fait correspondre les noms des propriétés en sortie avec des
modèles de transformation.

```
type: object
properties:
  {value} : {template} | {expression}
```

### Modèle de tableau
Le modèle de type `array`  décrit une structure qui sera retournée sous la forme d'un tableau
indexé.

Il fournit une requête de sélection des éléments à intégrer au tableau via une
instruction `select`:

```
type: array
select: {expression}
```

Il peut fournir la définitions des éléments à évaluer avec la structure 
`items`. 
Chaque élément de données sélectionné par l'instruction `select` se verra
appliquer le modèle.

```
type: array
select: {expression}
items: {template} | {expression}
```

Valeurs
-------
L'instruction `value` fournit une requête de sélection de la valeur de sortie
via une expression :

```
value: {expression}
```

Les expressions sont le plus souvent utilisées pour fournir des valeurs
de propriétés ou éléments de tableaux scalaires.


Exemples
--------

### Objet simple

Le modèle suivant va prodire un objet comportant 2 propriétés issues des données
sources de type objet, mais en modifiant les noms :

```
type: object
properties:
  targetProperty1: $.sourceProperty1
  targetProperty2: $.sourceProperty2
```

### Objet avec propriétés nommées dynamiquement

Le modèle suivant va prodire un objet comportant 2 propriétés dont **le nom et 
les valeurs** sont fournies par des expressions:

```
type: object
properties:
  $.path.to.sourcePropertyName1: $.path.to.sourcePropertyValue1
  $.path.to.sourcePropertyName2: $.path.to.sourcePropertyValue2
```

### Objet avec propriétés dynamiques

Le modèle suivant va prodire un objet comportant autant de propriétés que de résultats 
fournis par l'expression `select`, dont le nom et les valeurs sont fournies par des expressions:

```
type: object
select: $.path.to.array.of.items
properties:
  @.relative.path.to.sourcePropertyNames: @.relative.path.to.sourcePropertyValues
```

### Tableau de valeurs de propriété d'objet

```
type: array
select: $.sourceArray[*]
items: @.sourcePropertyName
```

