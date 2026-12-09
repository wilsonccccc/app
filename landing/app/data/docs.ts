import { servers } from "../../../openapi.json";

export const appOrigin = (
  import.meta.env.VITE_APP_URL || servers[0].url.replace(/\/api\/?$/, "")
).replace(/\/$/, "");

/** A page of the product itself (signup, signin, settings), served by the app. */
export function appUrl(path: string) {
  return `${appOrigin}${path}`;
}
