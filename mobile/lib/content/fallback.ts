import type { ContentPage, ContentSlug } from "@/lib/api/content";

/** US-901 §4.2 — bundled French copy used when the content API is unreachable. */
export const FALLBACK_PAGES: Record<ContentSlug, ContentPage> = {
  privacy: {
    slug: "privacy",
    title: "Politique de confidentialité",
    locale: "fr",
    rtl: false,
    updated_at: null,
    body_markdown:
      "# Politique de confidentialité\n\ninHaz traite vos données (téléphone, adresses, photos de colis, position du chauffeur pendant une course) uniquement pour fournir le service de livraison, conformément à la loi 09-08.\n\n- Vos données ne sont jamais vendues.\n- La position GPS n'est partagée que pendant une course active.\n- Vous pouvez demander la suppression de votre compte depuis le support.\n\nLa version complète s'affichera dès que la connexion sera rétablie.",
  },
  terms: {
    slug: "terms",
    title: "Conditions d'utilisation",
    locale: "fr",
    rtl: false,
    updated_at: null,
    body_markdown:
      "# Conditions d'utilisation\n\ninHaz met en relation des clients et des chauffeurs indépendants. Le prix est librement négocié ; le paiement se fait en espèces à la livraison. Une commission de plateforme est due par le chauffeur.\n\nLa version complète s'affichera dès que la connexion sera rétablie.",
  },
  about: {
    slug: "about",
    title: "À propos d'inHaz",
    locale: "fr",
    rtl: false,
    updated_at: null,
    body_markdown: "# À propos d'inHaz\n\ninHaz est la marketplace marocaine de transport de colis et de petits déménagements, avec négociation du prix en temps réel.",
  },
};
