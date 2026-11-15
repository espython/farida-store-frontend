/** `GET /wp-json/farida/v1/pages?lang=` (infra/wordpress/mu-plugins/farida-pages.php). */
export interface WpPageDto {
  key: string;
  title: string;
  /** HTML from the classic editor (wpautop + wp_kses_post). */
  content: string;
  /** ISO 8601, UTC. */
  modified: string;
}
