FROM node:20-alpine
ENV NODE_ENV=production
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm install --omit=dev --no-audit --no-fund
COPY server ./server
COPY scripts ./scripts
COPY public ./public
# Release info shown on the app's Me tab. Passed by the publish workflow; local builds leave it empty.
ARG BUILD_DATE=""
ARG RELEASE_TAG=""
ARG BUILD_COMMIT=""
RUN d=$(printf %s "$BUILD_DATE" | tr -cd '0-9TZ:.+-') \
 && t=$(printf %s "$RELEASE_TAG" | tr -cd 'A-Za-z0-9._+-') \
 && c=$(printf %s "$BUILD_COMMIT" | tr -cd 'a-f0-9' | cut -c1-7) \
 && sed -i "s/^const BUILD = .*/const BUILD = { date: '$d', tag: '$t', commit: '$c' };/" public/app.js \
 && grep -q "^const BUILD = { date: '$d'" public/app.js
USER node
EXPOSE 3000
CMD ["node", "server/index.js"]
