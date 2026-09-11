# Introduction

API REST de la plateforme BCEF (Seatle Expertise). Gestion des fournisseurs (véhicules, électroménager, transport, location), clients, annonces, KYC et paiements.

<aside>
    <strong>Base URL</strong>: <code>http://localhost:8000</code>
</aside>

    ## Espaces disponibles

    | Espace | Préfixe | Description |
    |--------|---------|-------------|
    | **Admin** | `/v1/admin` | Gestion complète de la plateforme |
    | **Fournisseur** | `/v1/provider` | Espace des fournisseurs inscrits |
    | **Client** | `/v1/client` | Catalogue public + activation compte |

    ## Authentification

    Toutes les routes protégées utilisent **Laravel Sanctum** avec un token Bearer.
    Obtenez votre token via `POST /v1/{espace}/auth/login`, puis incluez-le dans chaque requête :

    ```
    Authorization: Bearer {votre_token}
    ```

    <aside class="notice">
    Les routes publiques du catalogue client (<code>GET /v1/client/listings</code>, <code>GET /v1/client/categories</code>)
    ne nécessitent pas d'authentification.
    </aside>

