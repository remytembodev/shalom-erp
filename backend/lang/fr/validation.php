<?php

return [
    'required' => 'Le champ « :attribute » est obligatoire.',
    'required_if' => 'Le champ « :attribute » est obligatoire.',
    'email' => 'Le champ « :attribute » doit être une adresse e-mail valide.',
    'unique' => 'Cette valeur est déjà utilisée pour « :attribute ».',
    'exists' => 'La valeur choisie pour « :attribute » est invalide.',
    'in' => 'La valeur choisie pour « :attribute » est invalide.',
    'date' => 'Le champ « :attribute » doit être une date valide.',
    'before_or_equal' => 'Le champ « :attribute » ne peut pas être postérieur à :date.',
    'after_or_equal' => 'Le champ « :attribute » ne peut pas être antérieur à :date.',
    'numeric' => 'Le champ « :attribute » doit être un nombre.',
    'integer' => 'Le champ « :attribute » doit être un nombre entier.',
    'string' => 'Le champ « :attribute » doit être un texte.',
    'array' => 'Le champ « :attribute » est invalide.',
    'boolean' => 'Le champ « :attribute » est invalide.',
    'confirmed' => 'La confirmation de « :attribute » ne correspond pas.',
    'file' => 'Le champ « :attribute » doit être un fichier.',
    'mimes' => 'Le fichier doit être de type : :values.',
    'max' => [
        'numeric' => 'Le champ « :attribute » ne peut pas dépasser :max.',
        'string' => 'Le champ « :attribute » ne peut pas dépasser :max caractères.',
        'file' => 'Le fichier ne peut pas dépasser :max kilo-octets.',
        'array' => 'Le champ « :attribute » ne peut pas contenir plus de :max éléments.',
    ],
    'min' => [
        'numeric' => 'Le champ « :attribute » doit être au moins :min.',
        'string' => 'Le champ « :attribute » doit contenir au moins :min caractères.',
        'file' => 'Le fichier doit faire au moins :min kilo-octets.',
        'array' => 'Le champ « :attribute » doit contenir au moins :min éléments.',
    ],
    'password' => ['letters' => 'Le mot de passe doit contenir une lettre.', 'mixed' => 'Le mot de passe doit contenir une majuscule et une minuscule.', 'numbers' => 'Le mot de passe doit contenir un chiffre.', 'symbols' => 'Le mot de passe doit contenir un symbole.', 'uncompromised' => 'Ce mot de passe est apparu dans une fuite de données. Choisissez-en un autre.'],
    'attributes' => [
        'name' => 'nom', 'email' => 'e-mail', 'password' => 'mot de passe', 'nom' => 'nom', 'montant' => 'montant', 'date' => 'date', 'echeance' => 'échéance',
        'compte_id' => 'compte', 'categorie_id' => 'catégorie', 'libelle' => 'libellé', 'motif' => 'motif', 'titre' => 'titre', 'tiers_id' => 'client',
        'compte_rendu' => 'compte rendu', 'fichier' => 'fichier', 'devise' => 'devise', 'today' => "aujourd'hui", 'fin' => 'fin prévue', 'debut' => 'début',
    ],
];
