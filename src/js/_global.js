import { initializeStickyNavigation } from "./modules/StickyNavigation";
import { initializeScrollToTop } from "./modules/ScrollToTop";
import { initializeSmoothScroll } from "./modules/SmoothScroll";
import { initializeAnalytics } from "./modules/Analytics";

document.addEventListener("DOMContentLoaded", () => {
	initializeStickyNavigation();
	initializeScrollToTop();
	initializeSmoothScroll();
	initializeAnalytics();
});
