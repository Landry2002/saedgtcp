Transformation
==============

Le composant permet de transformer des structures de données
grâce à des modèles paramétrés.

Usage
-----

La classe `Processor` fournit le moteur d'application des modèles
aux données d'entrée pour fournir les données de sortie.

Le processeur ets instancié en fournissant un modèle d'application.
Une fois le moteur instancié, la méthode `transform` reçoit en paramètres 
les données en entrés et retourne les données transformées selon le modèle.

```

$transformationProcessor = new Processor($template);

$b = $transformationProcessor->transform($a);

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
  {name} : {template} | {value_expression}
```

```
type: object
templateProperties:
  {name_expression} : {template} | {value_expression}
```


### Modèle de tableau
Le modèle de type `array`  décrit une structure qui sera retournée sous la forme d'un tableau
indexé.

Il fournit une requête de sélection des éléments à intégrer au tableau via une
instruction `items`:

```
type: array
items: {values_expression}
```

```
type: array
templateItems: [value_expression, value_expression...]
```

Exemples
--------

### Objet simple

Le modèle suivant va prodire un objet comportant 2 propriétés issues des données
sources de type objet, mais en modifiant les noms :

```
type: object
properties:
  targetPropertyName1: $.sourceValueExpression1
  targetPropertyName2: $.sourceValueExpression2
```

### Objet avec propriétés nommées dynamiquement

Le modèle suivant va prodire un objet comportant 2 propriétés dont **le nom et 
les valeurs** sont fournies par des expressions:

```
type: object
templateProperties:
  $.sourceNameExpression1: $.sourceValueExpression1
  $.sourceNameExpression2: $.sourceValueExpression2
```

### Tableau de valeurs de propriété d'objet

```
type: array
items: @.sourcePropertyNameExpression
```

