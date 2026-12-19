.PHONY: hc_pplx hc_pplx_add hc_pplx_rm hc_pplx_run hc_pplx_attach hc_pplx_bridge hc_pplx_link

NAME ?= pplx

##@ PERPLEXITY HERDR

hc_pplx: ## herdr agent=perplexity
	HERDR_AGENT=perplexity docker exec -it \
      -u $(USER) \
      -w /app \
      $(PPLX_NAME) \
      perplexity

hc_pplx_add: ## connect running perplexity container to herdr as a machine
	@docker inspect -f '{{.State.Running}}' $(PPLX_NAME) 2>/dev/null | grep -q true \
	  || { echo "container $(PPLX_NAME) is not running (make pplx first)"; exit 1; }
	hc machine add --name $(PPLX_NAME) --install \
	  --via 'docker exec -i -u $(USER) -w /app $(PPLX_NAME) sh -c'

hc_pplx_rm: ## forget the machine (does not stop remote terminals)
	hc machine rm $(PPLX_NAME)

hc_pplx_run: ## start perplexity in a herdr terminal and return
	-hc run --bg --rm --on $(PPLX_NAME) --cwd /app --name $(NAME) perplexity

hc_pplx_attach: hc_pplx_run ## start perplexity (if needed) and attach to it
	hc attach $(PPLX_NAME)/$(NAME)

hc_pplx_bridge: ## socat bridge in pplx container (loopback of shared VPN netns)
	docker exec -d -u $(USER) -w /app $(PPLX_NAME) \
	  socat TCP-LISTEN:$(HC_BRIDGE_PORT),bind=127.0.0.1,reuseaddr,fork \
	  EXEC:'sh /app/.agents/herdr/bridge.sh'

hc_pplx_link: hc_pplx_bridge ## add pplx as machine "pplx" inside codex herdr-core
	docker exec -u $(USER) -w /app -e HC_BRIDGE_PORT=$(HC_BRIDGE_PORT) $(CODEX_NAME) \
	  hc machine add --name pplx --via 'sh /app/.agents/herdr/via-pplx.sh'
