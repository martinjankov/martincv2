/**
 * Analytics Module
 *
 * Tells Google Analytics what visitors do on the site: pressing a contact
 * button, starting and sending the contact form, tapping the email address,
 * leaving for Codeable or Upwork to hire, downloading the resume, opening a
 * service or a project, visiting a project's live site, filtering the
 * projects or the blog, opening an FAQ question, sharing an article and
 * leaving for a social profile.
 *
 * Nothing a visitor types is ever sent: no names, emails or form answers.
 * Only which thing was pressed and where on the page it sits.
 *
 * Events go through the dataLayer that Site Kit's Google tag reads, so they
 * follow the visitor's consent choice and are kept until the tag has loaded.
 */

type EventDetails = Record<string, string | number>;

declare global {
	interface Window {
		dataLayer?: unknown[];
	}
}

/** Places a visitor goes to hire: the event says which one. */
const HIRE_HOSTS: Record<string, string> = {
	"codeable.io": "codeable",
	"upwork.com": "upwork",
};

const SOCIAL_HOSTS: Record<string, string> = {
	"linkedin.com": "linkedin",
	"github.com": "github",
	"wordpress.org": "wordpress",
	"x.com": "x",
	"twitter.com": "x",
	"facebook.com": "facebook",
	"instagram.com": "instagram",
	"youtube.com": "youtube",
	"youtu.be": "youtube",
};

/** The share buttons under an article, by the address each one opens. */
const SHARE_LINKS: Array<[RegExp, string]> = [
	[/twitter\.com\/intent\/tweet|x\.com\/intent/, "x"],
	[/linkedin\.com\/sharing/, "linkedin"],
	[/facebook\.com\/sharer/, "facebook"],
	[/wa\.me\/\?text=|whatsapp\.com\/send/, "whatsapp"],
];

export class Analytics {
	private startedForms = new Set<string>();

	constructor() {
		document.addEventListener("click", (event) => this.onClick(event), true);
		document.addEventListener("focusin", (event) => this.onFocus(event));
		// Contact Form 7 announces a message that was accepted and mailed.
		document.addEventListener("wpcf7mailsent", (event) => this.onFormSent(event));
	}

	/**
	 * Queue an event exactly the way Google's own gtag() function does.
	 */
	private send(name: string, details: EventDetails = {}): void {
		window.dataLayer = window.dataLayer || [];
		// The Google tag only understands the arguments object, not a plain array.
		(function (..._args: unknown[]) {
			// eslint-disable-next-line prefer-rest-params
			window.dataLayer!.push(arguments);
		})("event", name, details);
	}

	private onClick(event: Event): void {
		const target = event.target as Element | null;
		const link = target?.closest<HTMLAnchorElement>("a[href]");

		if (link) {
			this.onLink(link);
			return;
		}

		const button = target?.closest<HTMLButtonElement>("button");

		if (button) {
			this.onButton(button);
		}
	}

	private onButton(button: HTMLButtonElement): void {
		// Only opening a question counts, not closing it again.
		if (button.matches(".faq-block__question")) {
			if (button.getAttribute("aria-expanded") !== "true") {
				this.send("faq_open", {
					question: (button.textContent || "").trim().slice(0, 90),
				});
			}
		} else if (button.matches(".projects-archive__filter")) {
			this.send("project_filter", { filter: button.dataset.filter || "all" });
		} else if (button.matches(".blog-archive__filter")) {
			this.send("blog_filter", { filter: button.dataset.filter || "all" });
		} else if (button.matches(".blog-archive__load-more")) {
			this.send("blog_load_more");
		} else if (button.matches("[data-share-copy]")) {
			this.send("share_click", { network: "copy_link", place: this.placeOf(button) });
		} else if (button.matches("[data-about-open]")) {
			this.send("project_about_open", { project: this.slugOf(window.location.pathname) });
		} else if (button.matches("[data-video-play]")) {
			this.send("project_video_play", { project: this.slugOf(window.location.pathname) });
		}
	}

	private onLink(link: HTMLAnchorElement): void {
		const href = link.getAttribute("href") || "";
		const place = this.placeOf(link);

		if (href.startsWith("mailto:")) {
			this.send("email_click", { place });
		} else if (href.startsWith("tel:")) {
			this.send("phone_click", { place });
		} else if (link.hasAttribute("download") || /\.pdf($|\?)/i.test(href)) {
			this.send("resume_download", { place });
		} else {
			this.onPageLink(link, place);
		}
	}

	private onPageLink(link: HTMLAnchorElement, place: string): void {
		let url: URL;

		try {
			url = new URL(link.href);
		} catch {
			return;
		}

		const host = url.hostname.replace(/^www\./, "");

		if (host !== window.location.hostname.replace(/^www\./, "")) {
			this.onOutboundLink(link, url, host, place);
			return;
		}

		// Every "Get in touch" and "Request a quote" button leads to the contact section.
		if (url.hash === "#contact") {
			this.send("contact_button_click", { place });
			return;
		}

		if (url.pathname === window.location.pathname) return;

		const service = url.pathname.match(/^\/service\/([^/]+)/);
		const project = url.pathname.match(/^\/project\/([^/]+)/);

		if (service) {
			this.send("service_click", { service: service[1], place });
		} else if (project) {
			this.send("project_click", { project: project[1], place });
		}
	}

	private onOutboundLink(link: HTMLAnchorElement, url: URL, host: string, place: string): void {
		const share = SHARE_LINKS.find(([pattern]) => pattern.test(url.href));

		if (link.matches(".single-post__share-button") && share) {
			this.send("share_click", { network: share[1], place });
			return;
		}

		if (link.matches(".single-project__live")) {
			this.send("project_live_click", {
				project: this.slugOf(window.location.pathname),
				destination: host,
			});
			return;
		}

		const hire = this.knownHost(HIRE_HOSTS, host);

		if (hire) {
			this.send("hire_click", {
				platform: hire,
				// Starting a consultation is a stronger sign than looking at the profile.
				kind: /tasks\/new|consultation/.test(url.href) ? "consultation" : "profile",
				place,
			});
			return;
		}

		const network = this.knownHost(SOCIAL_HOSTS, host);

		if (network) {
			this.send("social_click", { network, place });
		}
	}

	/**
	 * The first touch of a field counts as starting the contact form, once per form.
	 */
	private onFocus(event: Event): void {
		const form = (event.target as Element | null)?.closest<HTMLFormElement>(".wpcf7 form");
		const id = this.formId(form);

		if (!form || !id || this.startedForms.has(id)) return;

		this.startedForms.add(id);
		this.send("contact_form_start", { form_id: id, place: this.placeOf(form) });
	}

	private onFormSent(event: Event): void {
		const form =
			(event.target as Element | null)?.closest<HTMLFormElement>("form") ||
			(event.target as Element | null)?.querySelector<HTMLFormElement>("form") ||
			null;

		this.send("generate_lead", {
			form_id: this.formId(form) || "contact",
			place: form ? this.placeOf(form) : "content",
		});
	}

	/**
	 * Contact Form 7 keeps the form's number in a hidden field and in its wrapper's id.
	 */
	private formId(form: HTMLFormElement | null | undefined): string {
		if (!form) return "";

		const field = form.querySelector<HTMLInputElement>('input[name="_wpcf7"]');
		const wrapper = form.closest<HTMLElement>(".wpcf7")?.id.match(/^wpcf7-f(\d+)/);

		return field?.value || wrapper?.[1] || "";
	}

	private knownHost(hosts: Record<string, string>, host: string): string {
		const known = Object.keys(hosts).find(
			(name) => host === name || host.endsWith(`.${name}`),
		);

		return known ? hosts[known] : "";
	}

	/**
	 * The last part of a path: "/project/philcleanmk/" is "philcleanmk".
	 */
	private slugOf(path: string): string {
		return path.split("/").filter(Boolean).pop() || "home";
	}

	/**
	 * Where on the page something sits, in a word: the header, the footer,
	 * or the block or template it belongs to.
	 */
	private placeOf(element: Element): string {
		// Only the site header and footer: pages use <header> inside the content too.
		if (element.closest("header.site-header")) return "header";
		if (element.closest("footer.site-footer")) return "footer";

		// Every block's outer element carries one class named after it: "hero-block", "faq-block".
		const block = element.closest<HTMLElement>('[class*="-block"]');
		const name = Array.from(block?.classList || []).find((part) =>
			/^[a-z-]+-block$/.test(part),
		);

		if (name) return name.replace(/-block$/, "");

		if (element.closest('[class^="single-service"]')) return "service-page";
		if (element.closest('[class^="single-project"]')) return "project-page";
		if (element.closest('[class^="single-post"]')) return "article";
		if (element.closest('[class^="projects-archive"]')) return "projects-list";
		if (element.closest('[class^="services-archive"]')) return "services-list";
		if (element.closest('[class^="blog-archive"]')) return "blog";

		return "content";
	}
}

/**
 * Initialize Analytics
 */
export function initializeAnalytics(): void {
	new Analytics();
}
