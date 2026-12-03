document.addEventListener("alpine:init", () => {
    Alpine.data("appLayout", () => ({}));
});

document.addEventListener("DOMContentLoaded", () => {
    const html = document.documentElement;

    const sidebar = document.getElementById("sidebar");
    const sidebarToggle = document.getElementById("sidebarToggle");
    const sidebarOverlay = document.getElementById("sidebarOverlay");

    const themeToggle = document.getElementById("themeToggle");
    const themeIcon = document.getElementById("themeIcon");

    const fullscreenBtn = document.getElementById("fullscreenBtn");
    const fullscreenIcon = document.getElementById("fullscreenIcon");

    const dropdownBtn = document.getElementById("userDropdownBtn");
    const dropdownMenu = document.getElementById("userDropdownMenu");

    /*
    |--------------------------------------------------------------------------
    | Theme
    |--------------------------------------------------------------------------
    */

    function applyTheme(theme) {
        if (theme === "dark") {
            html.classList.add("dark");

            if (themeIcon) {
                themeIcon.innerHTML = `
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M12 3v1.5m0 15V21m8.25-9H21M3 12H1.5m15.364 6.364l1.06 1.06M5.576 5.576l-1.06-1.06m12.348-1.06l-1.06 1.06M5.576 18.424l-1.06 1.06M12 16.5A4.5 4.5 0 1012 7.5a4.5 4.5 0 000 9z"
                    />
                `;
            }
        } else {
            html.classList.remove("dark");

            if (themeIcon) {
                themeIcon.innerHTML = `
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M21.752 15.002A9.718 9.718 0 0112 21c-5.385 0-9.75-4.365-9.75-9.75a9.718 9.718 0 015.998-9.752 7.5 7.5 0 0010.504 10.504z"
                    />
                `;
            }
        }
    }

    function updateFullscreenIcon() {
        if (document.fullscreenElement) {
            fullscreenIcon.innerHTML = `
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M9 9H5.25V5.25M15 9h3.75V5.25M9 15H5.25v3.75M15 15h3.75v3.75"
            />
        `;
        } else {
            fullscreenIcon.innerHTML = `
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M3.75 9V5.25H7.5M20.25 9V5.25H16.5M3.75 15v3.75H7.5M20.25 15v3.75H16.5"
            />
        `;
        }
    }

    const savedTheme = localStorage.getItem("theme") || "light";

    applyTheme(savedTheme);
    updateFullscreenIcon();

    themeToggle?.addEventListener("click", () => {
        const isDark = html.classList.contains("dark");

        const newTheme = isDark ? "light" : "dark";

        localStorage.setItem("theme", newTheme);

        applyTheme(newTheme);
    });

    /*
    |--------------------------------------------------------------------------
    | Sidebar
    |--------------------------------------------------------------------------
    */

    const savedSidebar = localStorage.getItem("sidebar");

    if (savedSidebar === "collapsed" && window.innerWidth > 1024) {
        sidebar?.classList.add("collapsed");
    }

    sidebarToggle?.addEventListener("click", () => {
        if (window.innerWidth <= 1024) {
            sidebar?.classList.toggle("show");
            sidebarOverlay?.classList.toggle("show");

            return;
        }

        sidebar?.classList.toggle("collapsed");

        localStorage.setItem(
            "sidebar",
            sidebar?.classList.contains("collapsed") ? "collapsed" : "expanded",
        );
    });

    sidebarOverlay?.addEventListener("click", () => {
        sidebar?.classList.remove("show");
        sidebarOverlay?.classList.remove("show");
    });

    /*
    |--------------------------------------------------------------------------
    | Fullscreen
    |--------------------------------------------------------------------------
    */

    fullscreenBtn?.addEventListener("click", async () => {
        try {
            if (!document.fullscreenElement) {
                await document.documentElement.requestFullscreen();
            } else {
                await document.exitFullscreen();
            }
        } catch (e) {
            console.error(e);
        }
    });

    document.addEventListener("fullscreenchange", updateFullscreenIcon);

    /*
    |--------------------------------------------------------------------------
    | User Dropdown
    |--------------------------------------------------------------------------
    */

    dropdownBtn?.addEventListener("click", (e) => {
        e.stopPropagation();

        dropdownMenu?.classList.toggle("show");
    });

    dropdownMenu?.addEventListener("click", (e) => {
        e.stopPropagation();
    });

    document.addEventListener("click", () => {
        dropdownMenu?.classList.remove("show");
    });
});

(function () {
    const cache = new Map();
    const inflight = new Map();
    const cacheTtl = 20000;
    let navToken = 0;
    let shownUrl = window.location.href;
    const nativeFetch = window.fetch.bind(window);

    window.fetch = async function (input, init) {
        const response = await nativeFetch(input, init);
        const method = String(init?.method || "GET").toUpperCase();
        const url = typeof input === "string" ? input : input?.url || "";

        if (
            method !== "GET" &&
            method !== "HEAD" &&
            response.ok &&
            !url.includes("/draft")
        ) {
            cache.clear();
        }

        return response;
    };

    function cacheKey(url) {
        const parsed = new URL(url, window.location.href);
        return parsed.pathname + parsed.search;
    }

    function isSkippableLink(anchor, event) {
        if (!anchor || !anchor.getAttribute("href")) {
            return true;
        }

        if (
            event &&
            (event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey)
        ) {
            return true;
        }

        if (anchor.target && anchor.target !== "_self") {
            return true;
        }

        if (anchor.hasAttribute("download")) {
            return true;
        }

        const href = anchor.getAttribute("href");

        if (
            href.startsWith("#") ||
            href.startsWith("javascript:") ||
            href.startsWith("mailto:") ||
            href.startsWith("tel:")
        ) {
            return true;
        }

        const url = new URL(anchor.href, window.location.href);

        if (url.origin !== window.location.origin) {
            return true;
        }

        if (url.pathname === "/admin" || url.pathname.startsWith("/admin/")) {
            return true;
        }

        return false;
    }

    function loadDocument(url) {
        const key = cacheKey(url);
        const cached = cache.get(key);

        if (cached && Date.now() - cached.at < cacheTtl) {
            return Promise.resolve(cached);
        }

        if (inflight.has(key)) {
            return inflight.get(key);
        }

        const request = nativeFetch(url, {
            headers: { Accept: "text/html" },
            credentials: "same-origin",
        })
            .then(async (response) => {
                const html = await response.text();
                const record = {
                    html,
                    url: response.url,
                    redirected: response.redirected,
                    at: Date.now(),
                };
                const type = response.headers.get("content-type") || "";

                if (response.ok && !response.redirected && type.includes("text/html")) {
                    cache.set(key, record);
                }

                return record;
            })
            .finally(() => inflight.delete(key));

        inflight.set(key, request);

        return request;
    }

    function prefetch(url) {
        if (!url) {
            return;
        }

        const parsed = new URL(url, window.location.href);

        if (
            parsed.origin !== window.location.origin ||
            parsed.pathname === "/admin" ||
            parsed.pathname.startsWith("/admin/")
        ) {
            return;
        }

        loadDocument(parsed.href).catch(() => {});
    }

    function prefetchMenu() {
        document.querySelectorAll(".sidebar-menu a.menu-item").forEach((link) => {
            if (link.pathname === "/admin" || link.pathname.startsWith("/admin/")) {
                return;
            }

            prefetch(link.href);
        });
    }

    function assetUrl(value, base) {
        try {
            return new URL(value, base).href;
        } catch (error) {
            return new URL(value, window.location.href).href;
        }
    }

    function scriptAlreadyLoaded(src) {
        return [...document.scripts].some((script) => script.src === src);
    }

    async function ensureStyles(doc, base) {
        const pending = [];

        doc.querySelectorAll('link[rel="stylesheet"]').forEach((link) => {
            const hrefAttr = link.getAttribute("href");

            if (!hrefAttr) {
                return;
            }

            const href = assetUrl(hrefAttr, base);
            const existing = [...document.querySelectorAll('link[rel="stylesheet"]')].some(
                (item) => item.href === href,
            );

            if (existing) {
                return;
            }

            pending.push(
                new Promise((resolve) => {
                    const next = document.createElement("link");
                    next.rel = "stylesheet";
                    next.href = href;
                    next.onload = () => resolve();
                    next.onerror = () => resolve();
                    document.head.appendChild(next);
                }),
            );
        });

        await Promise.all(pending);
    }

    async function ensureScripts(doc, base) {
        const scripts = [...doc.querySelectorAll("body script")];

        for (const script of scripts) {
            const srcAttr = script.getAttribute("src");

            if (srcAttr) {
                const src = assetUrl(srcAttr, base);

                if (scriptAlreadyLoaded(src)) {
                    continue;
                }

                await new Promise((resolve, reject) => {
                    const next = document.createElement("script");
                    next.src = src;
                    next.onload = () => resolve();
                    next.onerror = () => reject(new Error("Gagal memuat " + src));
                    document.body.appendChild(next);
                });

                continue;
            }

            const code = script.textContent;

            if (!code || !code.trim()) {
                continue;
            }

            const next = document.createElement("script");
            next.textContent = code;
            document.body.appendChild(next);
        }
    }

    function syncActiveMenu(doc) {
        const nextLinks = [...doc.querySelectorAll(".sidebar-menu a.menu-item")];
        const currentLinks = [...document.querySelectorAll(".sidebar-menu a.menu-item")];

        nextLinks.forEach((link, index) => {
            currentLinks[index]?.classList.toggle("active", link.classList.contains("active"));
        });
    }

    async function navigate(url, options = {}) {
        const target = new URL(url, window.location.href);

        if (target.origin !== window.location.origin) {
            window.location.href = target.href;
            return;
        }

        if (cacheKey(target.href) === cacheKey(shownUrl)) {
            return;
        }

        const token = ++navToken;

        let record;

        try {
            record = await loadDocument(target.href);
        } catch (error) {
            window.location.href = target.href;
            return;
        }

        if (token !== navToken) {
            return;
        }

        const finalUrl = new URL(record.url, window.location.href);

        if (finalUrl.pathname === "/login" || finalUrl.pathname.startsWith("/login/")) {
            window.location.href = finalUrl.href;
            return;
        }

        const doc = new DOMParser().parseFromString(record.html, "text/html");
        const nextMain = doc.querySelector("main.app-content");
        const main = document.querySelector("main.app-content");

        if (!nextMain || !main) {
            window.location.href = target.href;
            return;
        }

        const base = record.url || target.href;

        try {
            await ensureStyles(doc, base);
            await ensureScripts(doc, base);
        } catch (error) {
            window.location.href = target.href;
            return;
        }

        if (token !== navToken) {
            return;
        }

        window.dispatchEvent(new CustomEvent("app:before-swap"));
        document.title = doc.title;

        const swapContent = () => {
            if (window.Alpine && typeof window.Alpine.destroyTree === "function") {
                window.Alpine.destroyTree(main);
            }

            const nodes = [...nextMain.childNodes].map((node) => document.importNode(node, true));
            main.replaceChildren(...nodes);
        };

        if (window.Alpine && typeof window.Alpine.mutateDom === "function") {
            window.Alpine.mutateDom(swapContent);
        } else {
            swapContent();
        }

        if (window.Alpine && typeof window.Alpine.initTree === "function") {
            window.Alpine.initTree(main);
        }

        syncActiveMenu(doc);
        document.getElementById("sidebar")?.classList.remove("show");
        document.getElementById("sidebarOverlay")?.classList.remove("show");
        document.getElementById("userDropdownMenu")?.classList.remove("show");
        window.scrollTo(0, 0);

        shownUrl = target.href;

        if (options.replace) {
            history.replaceState({ appNav: true }, "", target.href);
        } else if (options.push !== false) {
            history.pushState({ appNav: true }, "", target.href);
        }
    }

    window.appNavigate = navigate;

    document.addEventListener("click", (event) => {
        const anchor = event.target.closest?.("a[href]");

        if (isSkippableLink(anchor, event)) {
            return;
        }

        const url = new URL(anchor.href, window.location.href);

        if (url.pathname === window.location.pathname && url.search === window.location.search) {
            document.getElementById("sidebar")?.classList.remove("show");
            document.getElementById("sidebarOverlay")?.classList.remove("show");
            return;
        }

        event.preventDefault();
        navigate(url.href);
    });

    document.addEventListener("pointerenter", (event) => {
        const anchor = event.target.closest?.("a[href]");

        if (isSkippableLink(anchor)) {
            return;
        }

        prefetch(anchor.href);
    }, true);

    window.addEventListener("popstate", () => {
        setTimeout(() => {
            if (window.__blockAppPopstate) {
                window.__blockAppPopstate = false;
                return;
            }

            navigate(window.location.href, { push: false });
        }, 0);
    });

    window.addEventListener("load", () => {
        if ("requestIdleCallback" in window) {
            requestIdleCallback(() => prefetchMenu());
            return;
        }

        setTimeout(prefetchMenu, 300);
    });
})();
