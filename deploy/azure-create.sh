#!/usr/bin/env bash
# Paste into Azure Cloud Shell (Bash). Makes one small Ubuntu server in the student subscription, free sizes only,
# in the nearest region that the subscription allows and that has one left.
#   SSH_KEY='ssh-ed25519 AAAA...' bash azure-create.sh
set -u
: "${SSH_KEY:?Set SSH_KEY to the public key first}"
name=safelab-$(printf '%s' "$(az account show --query id -o tsv)" | sha256sum | cut -c1-6)
echo "Preparing the subscription, about a minute..."
for part in Compute Network Storage; do az provider register -n "Microsoft.$part" --wait -o none; done
# Student subscriptions may only use a few regions.
allowed=$(az policy assignment list -o json | jq -r '.. | (.allowedLocations?, .listOfAllowedLocations?) | .value? // empty | .[]' 2>/dev/null | sort -u)
near="southeastasia malaysiawest indonesiacentral eastasia japaneast koreacentral centralindia australiaeast uaenorth westeurope northeurope eastus westus2"
regions=$( { for r in $near; do { [ -z "$allowed" ] || grep -qx "$r" <<<"$allowed"; } && echo "$r"; done; echo "$allowed"; } | awk 'NF && !seen[$0]++')
echo "Regions to try:" $regions
: > azure-create.log
for region in $regions; do
    group=safelab-$region
    az group create -n "$group" -l "$region" -o none 2>>azure-create.log || continue
    for size in Standard_B2ats_v2 Standard_B1s; do
        echo "Trying $size in $region..."
        if az vm create -g "$group" -n safelab -l "$region" --size "$size" --image Canonical:ubuntu-24_04-lts:server:latest \
            --admin-username safelab --ssh-key-values "$SSH_KEY" --public-ip-sku Standard --public-ip-address-dns-name "$name" \
            --os-disk-size-gb 64 --storage-sku Premium_LRS -o none 2>>azure-create.log \
            && az vm open-port -g "$group" -n safelab --port 80,443 --priority 900 -o none 2>>azure-create.log; then
            echo "READY: $name.$region.cloudapp.azure.com ($size)"
            exit 0
        fi
    done
    az group delete -n "$group" --yes --no-wait -o none 2>>azure-create.log
done
echo "NOT CREATED. Send a screenshot of this:"
grep -oE '\((RequestDisallowedByAzure|SkuNotAvailable|QuotaExceeded|[A-Za-z]+)\)[^.]*\.' azure-create.log | sort | uniq -c | tail -15
exit 1
