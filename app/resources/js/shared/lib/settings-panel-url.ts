const PANEL_PARAM = "panel";
const SETTINGS_PANEL = "settings";
const SECTION_PARAM = "settings";

export const SETTINGS_SECTION_IDS = [
  "accounts",
  "posting-times",
  "ai-agents",
  "api",
  "webhooks",
] as const;

export type SettingsSectionId = (typeof SETTINGS_SECTION_IDS)[number];

/**
 * The props a settings-panel visit needs, for Inertia's `only`.
 *
 * The panel rides the page it is opened over, so without this, opening it is
 * an ordinary visit to that page: the server re-renders it and the client
 * re-fetches its deferred props, reloading the calendar, the inbox or the
 * analytics underneath a sheet that has nothing to do with them. Asking for
 * just these leaves the page's own props untouched.
 *
 * `quota` rides along because the Accounts section reports against it.
 */
export const SETTINGS_PANEL_PROPS = ["settings_panel", "quota"];

function urlParts(url: string) {
  const hashIndex = url.indexOf("#");
  const hash = hashIndex >= 0 ? url.slice(hashIndex) : "";
  const withoutHash = hashIndex >= 0 ? url.slice(0, hashIndex) : url;
  const queryIndex = withoutHash.indexOf("?");

  return {
    path: queryIndex >= 0 ? withoutHash.slice(0, queryIndex) : withoutHash,
    params: new URLSearchParams(queryIndex >= 0 ? withoutHash.slice(queryIndex + 1) : ""),
    hash,
  };
}

function withParams(path: string, params: URLSearchParams, hash: string) {
  const query = params.toString();

  return `${path}${query ? `?${query}` : ""}${hash}`;
}

export function isSettingsPanelOpen(url: string) {
  return urlParts(url).params.get(PANEL_PARAM) === SETTINGS_PANEL;
}

export function openSettingsPanelUrl(url: string) {
  const { path, params, hash } = urlParts(url);

  params.set(PANEL_PARAM, SETTINGS_PANEL);

  return withParams(path, params, hash);
}

export function settingsPanelSection(url: string): SettingsSectionId {
  const section = urlParts(url).params.get(SECTION_PARAM);

  return SETTINGS_SECTION_IDS.includes(section as SettingsSectionId)
    ? (section as SettingsSectionId)
    : "accounts";
}

export function settingsPanelSectionUrl(url: string, section: SettingsSectionId) {
  const { path, params, hash } = urlParts(url);

  params.set(PANEL_PARAM, SETTINGS_PANEL);
  params.set(SECTION_PARAM, section);

  return withParams(path, params, hash);
}

export function closeSettingsPanelUrl(url: string) {
  const { path, params, hash } = urlParts(url);

  params.delete(PANEL_PARAM);
  params.delete(SECTION_PARAM);

  return withParams(path, params, hash);
}
