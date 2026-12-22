import { defineConfig } from "i18next-cli";
import { I18N_LANGUAGES_ARRAY } from "./src/i18n";

export default defineConfig({
	locales: I18N_LANGUAGES_ARRAY,
	extract: {
		input: ["src/**/*.{ts,tsx}"],
		output: "public/i18n/{{language}}.json",
		defaultValue: "NO_TRANSLATION",
		removeUnusedKeys: false,
	},
});
