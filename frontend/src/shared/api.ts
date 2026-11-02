export type HealthResponse = {
  data: {
    plugin: string;
    version: string;
    status: "ok";
    time: string;
  };
};

export type ApiErrorBody = {
  code: string;
  message: string;
  data?: {
    status?: number;
  };
};

function restBase(): string {
  const fromBootstrap = window.cafe24Bootstrap?.restUrl;
  if (fromBootstrap && fromBootstrap.length > 0) {
    return fromBootstrap.endsWith("/") ? fromBootstrap : `${fromBootstrap}/`;
  }
  return "/wp-json/cafe24/v1/";
}

export async function fetchHealth(signal?: AbortSignal): Promise<HealthResponse> {
  const init: RequestInit = {
    method: "GET",
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
    },
  };
  if (signal) {
    init.signal = signal;
  }

  const response = await fetch(`${restBase()}health`, init);

  const payload: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    const error = payload as ApiErrorBody | null;
    throw new Error(error?.code ?? `http_${response.status}`);
  }

  return payload as HealthResponse;
}
