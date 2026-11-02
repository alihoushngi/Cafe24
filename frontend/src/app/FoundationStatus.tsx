import { useEffect, useState } from "react";
import { fetchHealth } from "@/shared/api";
import { useLocale } from "@/locale/LocaleContext";
import { Button } from "@/ui/Button";
import { Card } from "@/ui/Card";

type ConnectionState = "checking" | "ok" | "error" | "missing";

export function FoundationStatus() {
  const { t } = useLocale();
  const [state, setState] = useState<ConnectionState>("checking");
  const [detail, setDetail] = useState("");
  const [tick, setTick] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setState("checking");
    setDetail("");

    void fetchHealth(controller.signal)
      .then((payload) => {
        setState("ok");
        setDetail(`${payload.data.plugin} v${payload.data.version}`);
      })
      .catch((error: unknown) => {
        if (controller.signal.aborted) {
          return;
        }
        const message = error instanceof Error ? error.message : "unknown";
        setState(message.includes("404") || message === "rest_no_route" ? "missing" : "error");
        setDetail(message);
      });

    return () => controller.abort();
  }, [tick]);

  const label =
    state === "checking"
      ? t("checking")
      : state === "ok"
        ? t("connected")
        : state === "missing"
          ? t("pluginMissing")
          : t("disconnected");

  return (
    <Card aria-live="polite">
      <p className="c24-muted c24-status-line">{label}</p>
      {detail ? <p className="c24-muted">{detail}</p> : null}
      {state !== "ok" && state !== "checking" ? (
        <Button type="button" onClick={() => setTick((value) => value + 1)}>
          {t("retry")}
        </Button>
      ) : null}
    </Card>
  );
}
