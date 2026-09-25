<?php

namespace App\Support;

/**
 * Codes d'erreur d'authentification renvoyés dans le corps JSON, en plus du
 * statut HTTP.
 *
 * Le statut seul ne suffit pas au front-end : un 403 peut signifier « rôle
 * insuffisant » (afficher la page « accès refusé ») aussi bien que « compte
 * désactivé » (afficher l'écran de compte suspendu, sans purger la session).
 * Le champ `code` lève cette ambiguïté.
 */
final class ApiErrorCode
{
    /** Aucun token valide n'accompagne la requête. */
    public const UNAUTHENTICATED = 'UNAUTHENTICATED';

    /** Identifiants de connexion erronés. */
    public const INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';

    /** Le compte existe mais a été désactivé par l'administrateur. */
    public const ACCOUNT_DEACTIVATED = 'ACCOUNT_DEACTIVATED';

    /** Le compte est valide mais n'appartient pas à cet espace de connexion. */
    public const WRONG_SPACE = 'WRONG_SPACE';

    /** Le compte est actif mais son rôle ne couvre pas la route demandée. */
    public const FORBIDDEN_ROLE = 'FORBIDDEN_ROLE';

    /** Le compte client doit régler son accès à vie pour accéder au catalogue et aux annonces. */
    public const LIFETIME_ACCESS_REQUIRED = 'LIFETIME_ACCESS_REQUIRED';

    /** Message unique présenté partout pour un compte désactivé. */
    public const ACCOUNT_DEACTIVATED_MESSAGE = "Votre compte a été désactivé. Contactez l'administrateur BCEF pour le réactiver.";
}
