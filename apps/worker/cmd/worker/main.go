// Worker is the asynchronous agent runtime. It consumes lead.inbound events,
// retrieves authoritative context from Laravel, decides (System One model when
// DECISION_PROVIDER=openrouter, deterministic baseline otherwise) and submits
// an action proposal. The broker is acknowledged only after Laravel durably commits.
package main

import (
	"context"
	"encoding/json"
	"fmt"
	"net"
	"net/http"
	"os"
	"os/signal"
	"strings"
	"syscall"
	"time"

	"leadflow/worker/internal/config"
	"leadflow/worker/internal/consumer"
	"leadflow/worker/internal/laravel"
	"leadflow/worker/internal/orchestrator"
	"leadflow/worker/internal/policy"
	"leadflow/worker/internal/providers/chat"
	"leadflow/worker/internal/providers/decisions"
	"leadflow/worker/internal/telemetry"
)

func main() {
	if err := run(); err != nil {
		fmt.Fprintf(os.Stderr, "worker: %v\n", err)
		os.Exit(1)
	}
}

func run() error {
	cfg, err := config.Load()
	if err != nil {
		return err
	}

	log := telemetry.NewLogger(cfg.LogLevel)
	httpClient := laravel.NewClient(cfg.Laravel.BaseURL, cfg.Laravel.ServiceToken, cfg.Laravel.Timeout)

	var decisionsClient *decisions.Client
	if cfg.DecisionProvider == "openrouter" {
		decisionsClient = decisions.NewClientWithOptions(cfg.OpenRouter.BaseURL, cfg.OpenRouter.APIKey, cfg.OpenRouter.DecisionsModel, cfg.OpenRouter.DecisionsTimeout, decisions.Options{
			MaxRetries:       cfg.OpenRouter.MaxRetries,
			BreakerThreshold: cfg.OpenRouter.BreakerThreshold,
			BreakerCooldown:  cfg.OpenRouter.BreakerCooldown,
		})
	}
	var chatClient *chat.Client
	if model := cfg.OpenRouter.ChatModel; model != "" && !strings.Contains(model, "REPLACE") {
		chatClient = chat.NewClient(cfg.OpenRouter.BaseURL, cfg.OpenRouter.APIKey, model, cfg.OpenRouter.GenerationTimeout)
	}
	flow := orchestrator.New(httpClient, log, orchestrator.Options{
		DecisionProvider: cfg.DecisionProvider,
		Decisions:        decisionsClient,
		Chat:             chatClient,
		Thresholds: policy.ModelThresholds{
			IntentConfidence: cfg.Thresholds.IntentConfidence,
			RequiresHuman:    cfg.Thresholds.RequiresHuman,
		},
		RetrievalMode: cfg.Retrieval.Mode,
		SearchLimit:   cfg.Retrieval.Limit,
	})
	log.Info("decision provider configured", "provider", cfg.DecisionProvider, "model", cfg.OpenRouter.DecisionsModel, "summary_model_set", chatClient != nil)

	consumerCfg := consumer.Config{
		Host:            cfg.RabbitMQ.Host,
		Port:            cfg.RabbitMQ.Port,
		Username:        cfg.RabbitMQ.Username,
		Password:        cfg.RabbitMQ.Password,
		VHost:           cfg.RabbitMQ.VHost,
		Exchange:        cfg.RabbitMQ.Exchange,
		Queue:           cfg.RabbitMQ.Queue,
		RoutingKey:      cfg.RabbitMQ.RoutingKey,
		DLX:             cfg.RabbitMQ.DLX,
		DeadQueue:       cfg.RabbitMQ.DeadQueue,
		DeadLetterKey:   cfg.RabbitMQ.DeadLetterKey,
		Retry30sQueue:   cfg.RabbitMQ.Retry30sQueue,
		Retry2mQueue:    cfg.RabbitMQ.Retry2mQueue,
		Retry30sKey:     cfg.RabbitMQ.Retry30sKey,
		Retry2mKey:      cfg.RabbitMQ.Retry2mKey,
		Retry30sTTLms:   cfg.RabbitMQ.Retry30sTTLms,
		Retry2mTTLms:    cfg.RabbitMQ.Retry2mTTLms,
		MaxRedeliveries: cfg.RabbitMQ.MaxRedeliveries,
		Prefetch:        cfg.Worker.Prefetch,
		Concurrency:     cfg.Worker.Concurrency,
	}

	cons := consumer.New(consumerCfg, log, func(ctx context.Context, d consumer.Delivery) error {
		msgCtx, cancel := context.WithTimeout(ctx, cfg.Worker.ProviderTimeout)
		defer cancel()
		return flow.Handle(msgCtx, d)
	})

	readinessClient := &http.Client{Timeout: 2 * time.Second}
	ready := func() bool { return cons.Ready() }
	healthServer, err := startHealthServer(cfg.Health.Addr, ready, func() bool {
		ctx, cancel := context.WithTimeout(context.Background(), 2*time.Second)
		defer cancel()
		req, err := http.NewRequestWithContext(ctx, http.MethodGet, cfg.Laravel.BaseURL+"/health/live", nil)
		if err != nil {
			return false
		}
		resp, err := readinessClient.Do(req)
		if err != nil {
			return false
		}
		defer resp.Body.Close()
		return resp.StatusCode == http.StatusOK
	})
	if err != nil {
		return err
	}
	defer func() { _ = healthServer.Close() }()

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGTERM, syscall.SIGINT)
	defer stop()

	log.Info("worker starting", "health_addr", cfg.Health.Addr, "prefetch", cfg.Worker.Prefetch)
	if err := cons.Run(ctx); err != nil {
		return err
	}

	log.Info("worker stopped")
	return nil
}

func startHealthServer(addr string, live func() bool, ready func() bool) (*http.Server, error) {
	mux := http.NewServeMux()
	mux.HandleFunc("/healthz", func(w http.ResponseWriter, _ *http.Request) {
		writeJSON(w, http.StatusOK, map[string]string{"status": "live"})
	})
	mux.HandleFunc("/readyz", func(w http.ResponseWriter, _ *http.Request) {
		if live() && ready() {
			writeJSON(w, http.StatusOK, map[string]string{"status": "ready"})
			return
		}
		w.WriteHeader(http.StatusServiceUnavailable)
		writeJSON(w, http.StatusServiceUnavailable, map[string]string{"status": "unavailable"})
	})

	server := &http.Server{Addr: addr, Handler: mux, ReadHeaderTimeout: 5 * time.Second}

	ln, err := net.Listen("tcp", addr)
	if err != nil {
		return nil, fmt.Errorf("health server listen %s: %w", addr, err)
	}

	go func() { _ = server.Serve(ln) }()
	return server, nil
}

func writeJSON(w http.ResponseWriter, status int, body map[string]string) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(body)
}
