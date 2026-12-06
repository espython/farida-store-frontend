/** GET /wp-json/farida/v1/contact-info (farida-store-info.php). Every field may be empty. */
export interface WpContactInfoDto {
  phone?: unknown;
  whatsapp?: unknown;
  email?: unknown;
  address?: { en?: unknown; ar?: unknown } | null;
  hours?: { en?: unknown; ar?: unknown } | null;
  map?: { lat?: unknown; lng?: unknown } | null;
  social?: Record<string, unknown> | null;
}
