#!/bin/bash

SCRIPT_PATH=`dirname $(readlink -f "$0")`;

cd $SCRIPT_PATH

source 0-config.sh

# Run test job
php cli.php UPDATE digitalResource/digitalResource/Hash/Batch resourcesNumber="4" duration="5000" -tokenfile:"$SCRIPT_PATH/0-token.txt" -accept:application/json
