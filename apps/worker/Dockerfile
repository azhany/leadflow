# LeadFlow Go worker image (STORY-028). Static binary, non-root runtime.
FROM golang:1.27-alpine AS build
WORKDIR /src
ENV CGO_ENABLED=0
COPY apps/worker/go.mod apps/worker/go.sum ./
RUN go mod download
COPY apps/worker ./
RUN go build -trimpath -ldflags="-s -w" -o /out/worker ./cmd/worker

FROM alpine:3.22
RUN apk upgrade --no-cache && apk add --no-cache ca-certificates tzdata \
    && adduser -D -u 10001 app
COPY --from=build /out/worker /usr/local/bin/worker
USER app
EXPOSE 9100
ENTRYPOINT ["/usr/local/bin/worker"]
