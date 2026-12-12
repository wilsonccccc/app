import { Link, Outlet } from "react-router";
import { SiteHeader } from "~/components/site-header";
import { repositoryUrl } from "~/lib/meta";
import { telemetry } from "~/lib/telemetry";

export default function AppLayout() {
  return (
    <div className="flex min-h-svh flex-col">
      <a
        className="fixed top-2 left-4 z-100 -translate-y-24 rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground focus:translate-y-0"
        href="#main-content"
      >
        Skip to content
      </a>
      <SiteHeader />
      <Outlet />
      <footer className="mt-auto border-t py-10">
        <div className="mx-auto grid w-full max-w-7xl grid-cols-2 gap-8 px-4 sm:px-6 md:grid-cols-[2fr_1fr_1fr_1fr] lg:px-8">
          <div className="col-span-2 md:col-span-1">
            <Link className="shrink-0 text-xl font-semibold tracking-tight text-foreground" to="/">
              Zilfu
            </Link>
            <p className="mt-3 max-w-xs text-sm leading-6 text-muted-foreground">
              Your open-source, all-in-one social media scheduling tool. Manage every account, grow
              your audience, and stay consistent without paying more as you grow.
            </p>
            <p className="mt-4 text-xs text-muted-foreground">
              © {new Date().getFullYear()} Zilfu. Made with care.
            </p>
          </div>
          <div>
            <h2 className="text-sm font-medium">Product</h2>
            <ul className="mt-4 grid list-none gap-2 text-sm text-muted-foreground [&_a:hover]:text-foreground">
              <li>
                <a href="/pricing">Pricing</a>
              </li>
              <li>
                <Link to="/features/scheduling">Scheduling</Link>
              </li>
              <li>
                <Link to="/features/approvals">Approvals</Link>
              </li>
              <li>
                <Link to="/features/analytics">Analytics</Link>
              </li>
              <li>
                <Link to="/features/link-in-bio">Link in bio</Link>
              </li>
              <li>
                <Link to="/agents">AI agents</Link>
              </li>
            </ul>
          </div>
          <div>
            <h2 className="text-sm font-medium">Resources</h2>
            <ul className="mt-4 grid list-none gap-2 text-sm text-muted-foreground [&_a:hover]:text-foreground">
              <li>
                <Link to="/docs">Docs</Link>
              </li>
              <li>
                <a href="/docs/api">API reference</a>
              </li>
              <li>
                <Link to="/blog">Blog</Link>
              </li>
              <li>
                <Link to="/changelog">Changelog</Link>
              </li>
              <li>
                <a href={repositoryUrl} target="_blank" rel="noopener">
                  GitHub
                </a>
              </li>
              <li>
                <Link to="/tools">Free tools</Link>
              </li>
              <li>
                <Link to="/vs">Comparisons</Link>
              </li>
              <li>
                <Link to="/for/agencies">For agencies</Link>
              </li>
              <li>
                <Link to="/for/business">For business</Link>
              </li>
            </ul>
          </div>
          <div>
            <h2 className="text-sm font-medium">Company</h2>
            <ul className="mt-4 grid list-none gap-2 text-sm text-muted-foreground [&_a:hover]:text-foreground">
              <li>
                <a href="https://status.zilfu.app/">Status</a>
              </li>
              <li>
                <Link to="/terms">Terms of service</Link>
              </li>
              <li>
                <Link to="/privacy">Privacy policy</Link>
              </li>
              <li>
                <button
                  type="button"
                  className="cursor-pointer hover:text-foreground"
                  onClick={telemetry.openSettings}
                >
                  Cookie settings
                </button>
              </li>
              <li>
                <a href="/sitemap.xml">Sitemap</a>
              </li>
              <li>
                <a href="/llms.txt">llms.txt</a>
              </li>
            </ul>
          </div>
        </div>
      </footer>
    </div>
  );
}
