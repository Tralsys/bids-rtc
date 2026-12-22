import {
	Alert, Box, Button, Card, CardContent, Chip, LinearProgress, Stack,
	Table, TableBody, TableCell, TableContainer, TableHead, TableRow, Typography,
} from "@mui/material";
import { ReactNode, useEffect, useState } from "react";
import { Administrator, AdminStatistics, AdminStatus, adminApiClient } from "../api/adminApi";

const numberFormat = new Intl.NumberFormat("ja-JP");
const timeFormat = new Intl.DateTimeFormat("ja-JP", {
	dateStyle: "short",
	timeStyle: "medium",
});

function DetailList({ entries }: { entries: [string, ReactNode][] }) {
	return (
		<Box component="dl" sx={{
			m: 0,
			display: "grid",
			gridTemplateColumns: "minmax(0, 1fr) auto",
			columnGap: 2,
			rowGap: 1.5,
			alignItems: "center",
		}}>
			{entries.map(([label, value]) => (
				<Box key={label} sx={{ display: "contents" }}>
					<Typography component="dt" color="text.secondary">{label}</Typography>
					<Typography component="dd" sx={{ m: 0, textAlign: "right", fontWeight: 600 }}>
						{value}
					</Typography>
				</Box>
			))}
		</Box>
	);
}

function Panel<T>({ title, data, failure, children }: {
	title: string;
	data: T | null | undefined;
	failure: string;
	children: (data: T) => ReactNode;
}) {
	return (
		<Card variant="outlined" component="section">
			<CardContent>
				<Typography component="h3" variant="h6" sx={{ mb: 2 }}>{title}</Typography>
				{data === undefined ? <LinearProgress aria-label={"取得中 " + title} />
					: data === null ? <Alert severity="error">{failure}</Alert>
					: children(data)}
			</CardContent>
		</Card>
	);
}

function OverviewPanels() {
	const [status, setStatus] = useState<AdminStatus | null>();
	const [statistics, setStatistics] = useState<AdminStatistics | null>();
	const [administrators, setAdministrators] = useState<Administrator[] | null>();

	useEffect(() => {
		const controller = new AbortController();
		let disposed = false;
		const timeout = window.setTimeout(() => controller.abort(), 15000);

		void Promise.all([
			adminApiClient.getStatus(controller.signal).then((data) => {
				if (!disposed) setStatus(data);
			}),
			adminApiClient.getStatistics(controller.signal).then((data) => {
				if (!disposed) setStatistics(data);
			}),
			adminApiClient.getAdministrators(controller.signal).then((data) => {
				if (!disposed) setAdministrators(data);
			}),
		]).finally(() => window.clearTimeout(timeout));

		return () => {
			disposed = true;
			window.clearTimeout(timeout);
			controller.abort();
		};
	}, []);

	return (
		<Stack spacing={2}>
			<Box sx={{
				display: "grid",
				gap: 2,
				gridTemplateColumns: { xs: "minmax(0, 1fr)", md: "repeat(3, minmax(0, 1fr))" },
			}}>
				<Panel title="稼働状況" data={status} failure="APIの稼働状況を確認できませんでした。">
					{(status) => (
						<DetailList entries={[
							["API", <Chip size="small" color="success" label="応答あり" />],
							["データベース", status.databaseAvailable
								? <Chip size="small" color="success" label="接続可" />
								: <Chip size="small" color="error" label="接続できません" />],
							["リリースID", status.release ?? "取得できません"],
							["APIバージョン", status.apiVersion],
							["確認時刻", timeFormat.format(new Date(status.checkedAt))],
						]} />
					)}
				</Panel>
				<Panel title="シグナリング統計" data={statistics} failure="シグナリング統計を取得できませんでした。">
					{({ signaling }) => (
						<Stack spacing={1.5}>
							<Typography variant="body2" color="text.secondary">
								直近{signaling.windowMinutes}分に受け付けたオファー
							</Typography>
							<DetailList entries={[
								["オファー", numberFormat.format(signaling.offers)],
								["応答あり", numberFormat.format(signaling.answered)],
								["応答待ち", numberFormat.format(signaling.pending)],
								["最長の待ち時間", signaling.oldestPendingSeconds === null
									? "—"
									: numberFormat.format(signaling.oldestPendingSeconds) + "秒"],
							]} />
						</Stack>
					)}
				</Panel>
				<Panel title="登録統計" data={statistics} failure="登録統計を取得できませんでした。">
					{({ registrations, checkedAt }) => (
						<Stack spacing={1.5}>
							<DetailList entries={[
								["登録アプリ", numberFormat.format(registrations.applications)],
								["登録クライアント", numberFormat.format(registrations.clients)],
								["新規アプリ（24時間）", numberFormat.format(registrations.newApplications)],
								["新規クライアント（24時間）", numberFormat.format(registrations.newClients)],
							]} />
							<Typography variant="body2" color="text.secondary">
								集計時刻 {timeFormat.format(new Date(checkedAt))}
							</Typography>
						</Stack>
					)}
				</Panel>
			</Box>
			<Panel title="管理者一覧" data={administrators} failure="Firebaseから管理者一覧を取得できませんでした。">
				{(administrators) => administrators.length === 0 ? (
					<Typography color="text.secondary">管理者は登録されていません。</Typography>
				) : (
					<TableContainer>
						<Table size="small" aria-label="管理者一覧">
							<TableHead>
								<TableRow>
									<TableCell>表示名</TableCell>
									<TableCell>メールアドレス</TableCell>
									<TableCell>Firebase UID</TableCell>
									<TableCell>状態</TableCell>
								</TableRow>
							</TableHead>
							<TableBody>
								{administrators.map((admin) => (
									<TableRow key={admin.uid}>
										<TableCell>{admin.displayName ?? "—"}</TableCell>
										<TableCell>{admin.email ?? "—"}</TableCell>
										<TableCell sx={{ fontFamily: "monospace" }}>{admin.uid}</TableCell>
										<TableCell>{admin.disabled ? "無効" : "有効"}</TableCell>
									</TableRow>
								))}
							</TableBody>
						</Table>
					</TableContainer>
				)}
			</Panel>
		</Stack>
	);
}

export default function AdminOverview({ onClickBack }: { onClickBack: () => void }) {
	const [revision, setRevision] = useState(0);

	return (
		<Stack spacing={2} sx={{ my: 2 }}>
			<Stack direction="row" spacing={2} alignItems="center">
				<Button variant="outlined" onClick={onClickBack}>戻る</Button>
				<Typography component="h2" variant="h5" sx={{ flex: 1 }}>管理概要</Typography>
				<Button variant="outlined" onClick={() => setRevision((value) => value + 1)}>更新</Button>
			</Stack>
			<OverviewPanels key={revision} />
		</Stack>
	);
}
