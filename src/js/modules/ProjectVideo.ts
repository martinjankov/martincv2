/**
 * Project Video Module
 *
 * A case study's YouTube video starts as a cover picture with a play
 * button. Nothing is loaded from YouTube until the visitor presses play;
 * then the player takes the cover's place, from the privacy-enhanced
 * youtube-nocookie.com address, and starts playing.
 */

const VIDEO_ID = /^[A-Za-z0-9_-]{11}$/;

export function initializeProjectVideo(): void {
	document.querySelectorAll<HTMLElement>("[data-video]").forEach((wrapper) => {
		const id = wrapper.dataset.video || "";
		const button = wrapper.querySelector<HTMLButtonElement>("[data-video-play]");

		if (!button || !VIDEO_ID.test(id)) {
			return;
		}

		button.addEventListener("click", () => {
			const player = document.createElement("iframe");
			player.src = `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0&modestbranding=1`;
			player.title = wrapper.dataset.videoTitle || "Video";
			player.allow = "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";
			player.allowFullscreen = true;
			player.referrerPolicy = "strict-origin-when-cross-origin";
			player.className = "single-project__video-player";

			button.replaceWith(player);
			wrapper.classList.add("is-playing");
			player.focus();
		});
	});
}
