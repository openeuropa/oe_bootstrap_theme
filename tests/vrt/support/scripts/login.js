// Global pre hook: log in to Drupal. The engine saves the resulting session
// and reuses it in every scenario.
//
// Options (all optional):
//   loginPath  Login page, relative to the base URL.  Default "user/login".
//   userEnv    Env variable holding the user name.    Default "DRUPAL_USER".
//   passEnv    Env variable holding the password.     Default "DRUPAL_PASS".
// Without the variables set, the credentials are admin / admin.
module.exports = async ({ page, baseUrl, options = {} }) => {
  const { loginPath = "user/login", userEnv = "DRUPAL_USER", passEnv = "DRUPAL_PASS" } = options;
  const user = process.env[userEnv] || "admin";
  const pass = process.env[passEnv] || "admin";

  await page.goto(`${baseUrl}${loginPath.replace(/^\/+/, "")}`, { waitUntil: "networkidle" });
  await page.waitForSelector('input[name="name"]', { state: "visible", timeout: 15000 });
  await page.fill('input[name="name"]', user);
  await page.fill('input[name="pass"]', pass);
  await page.click('input#edit-submit, button#edit-submit, input[type="submit"]');

  // The admin toolbar is only rendered for logged-in users.
  await page.waitForSelector(".toolbar", { state: "attached", timeout: 10000 });
};
