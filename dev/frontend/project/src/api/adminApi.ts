import { auth } from "../firebase/firebase";
import { API_BASE_PATH } from "../constants";

export interface LogFile {
	name: string;
	size: number;
	modified: string;
}

export interface LogsListResponse {
	logs: LogFile[];
}

export interface LogContentResponse {
	filename: string;
	content: string;
	lines: number;
}

export interface AdminStatus {
	apiVersion: string;
	databaseAvailable: boolean;
	checkedAt: string;
	release: string | null;
}

export interface AdminStatistics {
	checkedAt: string;
	signaling: {
		windowMinutes: number;
		offers: number;
		answered: number;
		pending: number;
		oldestPendingSeconds: number | null;
	};
	registrations: {
		applications: number;
		newApplications: number;
		clients: number;
		newClients: number;
	};
}

export interface Administrator {
	uid: string;
	email: string | null;
	displayName: string | null;
	disabled: boolean;
}

class AdminApiClient {
	private async getHeaders(): Promise<HeadersInit> {
		const token = await auth.currentUser?.getIdToken();
		return {
			"Content-Type": "application/json",
			...(token ? { Authorization: `Bearer ${token}` } : {}),
		};
	}

	private async getOverview<T>(
		path: string,
		signal: AbortSignal,
	): Promise<{ data: T; response: Response } | null> {
		try {
			const response = await fetch(API_BASE_PATH + path, {
				headers: await this.getHeaders(),
				signal,
			});
			if (!response.ok) {
				return null;
			}
			return { data: await response.json(), response };
		} catch {
			return null;
		}
	}

	async getStatus(signal: AbortSignal): Promise<AdminStatus | null> {
		const result = await this.getOverview<Omit<AdminStatus, "release">>("/admin/status", signal);
		return result && {
			...result.data,
			release: result.response.headers.get("X-Bids-Release"),
		};
	}

	async getStatistics(signal: AbortSignal): Promise<AdminStatistics | null> {
		const result = await this.getOverview<AdminStatistics>("/admin/statistics", signal);
		return result?.data ?? null;
	}

	async getAdministrators(signal: AbortSignal): Promise<Administrator[] | null> {
		const result = await this.getOverview<{ administrators: Administrator[] }>("/admin/administrators", signal);
		return result?.data.administrators ?? null;
	}

	async getLogsList(): Promise<LogsListResponse> {
		const headers = await this.getHeaders();
		const response = await fetch(`${API_BASE_PATH}/admin/logs`, {
			method: "GET",
			headers,
		});

		if (!response.ok) {
			throw new Error(`Failed to fetch logs list: ${response.statusText}`);
		}

		return response.json();
	}

	async getLogContent(
		filename: string,
		lines: number = 1000
	): Promise<LogContentResponse> {
		const headers = await this.getHeaders();
		const url = new URL(
			`${API_BASE_PATH}/admin/logs/${encodeURIComponent(filename)}`,
			window.location.origin,
		);
		url.searchParams.set("lines", lines.toString());

		const response = await fetch(url.toString(), {
			method: "GET",
			headers,
		});

		if (!response.ok) {
			throw new Error(`Failed to fetch log content: ${response.statusText}`);
		}

		return response.json();
	}
}

export const adminApiClient = new AdminApiClient();
