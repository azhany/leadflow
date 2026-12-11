// Package telemetry sets up structured JSON logging with stable operational fields.
package telemetry

import (
	"io"
	"log/slog"
	"os"
	"strings"
)

func NewLogger(level string) *slog.Logger {
	var lvl slog.Level
	switch strings.ToLower(strings.TrimSpace(level)) {
	case "debug":
		lvl = slog.LevelDebug
	case "warn", "warning":
		lvl = slog.LevelWarn
	case "error":
		lvl = slog.LevelError
	default:
		lvl = slog.LevelInfo
	}

	handler := slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{Level: lvl})
	return slog.New(newRedactingHandler(handler))
}

// Writer returns a plain io.Writer for tests.
func Writer(w io.Writer, level slog.Level) *slog.Logger {
	return slog.New(newRedactingHandler(slog.NewJSONHandler(w, &slog.HandlerOptions{Level: level})))
}
