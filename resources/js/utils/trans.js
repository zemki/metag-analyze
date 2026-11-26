/**
 * Looks up an interface text in window.trans, which the layout fills from
 * resources/lang/{locale}.json. The key is the English text, so a missing or
 * empty translation shows the English. Placeholders work as in Laravel's
 * __(): trans('Delete :name?', { name }) replaces :name.
 */
export function trans(key, replace = {}) {
  if (typeof key !== "string") {
    return "";
  }
  const table = typeof window !== "undefined" && window.trans && typeof window.trans === "object" ? window.trans : {};
  const value = table[key];
  let text = typeof value === "string" && value !== "" ? value : key;
  // Longest names first, so :name does not eat the start of :names
  Object.keys(replace || {})
    .sort((a, b) => b.length - a.length)
    .forEach((name) => {
      text = text.split(`:${name}`).join(String(replace[name]));
    });
  return text;
}
