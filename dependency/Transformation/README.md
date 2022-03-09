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

Exemple simple :
```
type: object
properties:
  property1 : $.path.to.data
  property2 : $.path.to.data2
```

Lorsque la liste des propriétés est fournie par une sélection, la structure `templateProperties`
permet de fournir les expressions pour les noms et d'y faire correspondre les expressions
pour les valeurs correspondantes.

```
type: object
templateProperties:
  {name_expression} : {template} | {value_expression}
```

Exemple simple :
```
type: object
templateProperties:
  $.path.to.names : $.path.to.data
```


### Modèle de tableau
Le modèle de type `array`  décrit une structure qui sera retournée sous la forme d'un tableau
indexé.

Il fournit une requête de sélection des éléments à intégrer au tableau via une
instruction `items`:

```
type: array
items: {template} | {value_expression}
```

L'instruction `items` peut contenir une expression simple qui va fournir les valeurs
du tableau. Elle peut aussi contenir un modèle pour transformer les valeurs
sélectionnées.


Exemple simple :
```
type: array
items: $.path.to.items
```

Exemple avec transformation en objet:
```
type: array
items: 
  select: $.path.to.items
  type: object
  properties :
    ...
```

La structure `templateItems` permet de définir une collection d'expressions dont chacune
va fournir une valeur pour le tableau résultant :

```
type: array
templateItems: [value_expression1, value_expression2...]
```

## Langage de requête


Sélectionner dans un tableau d'objets "pets" le nom des animaux de l'espèce "dog":
```
$.pets[?(@.kind=="dog")].name
```

Sélectionner dans le contexte donné une propriété de l'objet en cours (dans une boucle par exemple) :
```
@.name
```