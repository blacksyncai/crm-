import{r as h,j as t,c as Ut}from"./index-Bk8vT4bD.js";import{u as It,A as Bt,m as st,a as qt,b as Je}from"./arrow-up-CPkB0FwZ.js";import{S as Wt}from"./sparkles-CvoYp9px.js";import{c as me,X as St,C as Qe,M as Yt}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const kt={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};kt.node;const Gt=me(kt),jt={name:"mic-off",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M15 9.34V5a3 3 0 0 0-5.68-1.33",key:"1gzdoj"}],["path",{d:"M16.95 16.95A7 7 0 0 1 5 12v-2",key:"cqa7eg"}],["path",{d:"M18.89 13.23A7 7 0 0 0 19 12v-2",key:"16hl24"}],["path",{d:"m2 2 20 20",key:"1ooewy"}],["path",{d:"M9 9v3a3 3 0 0 0 5.12 2.12",key:"r2i35w"}]]};jt.node;const Kt=me(jt),At={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};At.node;const Xt=me(At),Tt={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};Tt.node;const $t=me(Tt),Et={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};Et.node;const Vt=me(Et),Rt={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};Rt.node;const Jt=me(Rt),Ct={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};Ct.node;const Qt=me(Ct);function Ht(e){let o=e;return()=>{o=o+1831565813|0;let u=Math.imul(o^o>>>15,1|o);return u=u+Math.imul(u^u>>>7,61|u)^u,((u^u>>>14)>>>0)/4294967296}}const Zt=e=>Math.min(1,Math.max(0,e));function Ze(e,o,u){const f=Zt((u-e)/(o-e));return f*f*(3-2*f)}function Fe(e,o,u){const f=Math.max(u-Math.abs(e-o),0)/u;return Math.max(e,o)+f*f*u*.25}function zt(e){const o=Math.hypot(e[0],e[1],e[2])||1;return[e[0]/o,e[1]/o,e[2]/o]}function Pt(e,o){const u=new Float32Array(e*3),f=new Float32Array(e*3);for(let g=0;g<e;g++){const[C,S]=o(g);u.set(C,g*3),f.set(S,g*3)}return{pos:u,nor:f}}const _e=1,en=-1.1,Ee=.05,et=.16,je=-.1;function ve(e){const o=(e-.5)/.5;let u=0,f=0;if(Math.abs(o)<1){const S=Math.sqrt(1-o*o);u=.37*S*(1+.3*o),f=.42*S*(1+.2*o)}let g=0,C=0;if(e<.3){const S=et+(je-e)*1.9;g=-Fe(-Fe(et,S,.16),-1,.3),C=et+.14*Ze(je,je-.5,e)}return{rx:Fe(u,g,.03),rz:Fe(f,C,.03),cz:-.03+.07*Ze(-.1,.25,e),n:2+.6*Ze(je-.05,je-.55,e)}}function Ae(e,o){const{rx:u,rz:f,cz:g,n:C}=ve(e),S=Math.cos(o),n=Math.sin(o),k=2/C;return[u*Math.sign(S)*Math.abs(S)**k,e,g+f*Math.sign(n)*Math.abs(n)**k]}function tn(e){const o=Ht(7),u=600,f=(_e-en)/u,g=new Float32Array(u);let C=0;for(let n=0;n<u;n++){const k=ve(_e-n*f),H=ve(_e-(n+1)*f),d=k.rx+k.rz+H.rx+H.rz,x=Math.hypot(f,(H.rx+H.rz-k.rx-k.rz)/2);C+=d*x,g[n]=C}const S=.004;return Pt(e,()=>{const n=o()*C;let k=0,H=u-1;for(;k<H;){const w=k+H>>1;g[w]<n?k=w+1:H=w}const d=_e-(k+o())*f,{rx:x,rz:m}=ve(d),O=Math.max(x,m)||1;let v=0;for(let w=0;w<12;w++){v=o()*Math.PI*2;const X=Math.hypot(x*Math.sin(v),m*Math.cos(v));if(o()*O<=X)break}const U=Ae(d,v),D=Ae(d,v+S),y=Ae(d,v-S),P=Ae(d+S,v),I=Ae(d-S,v),G=[D[0]-y[0],D[1]-y[1],D[2]-y[2]],E=[P[0]-I[0],P[1]-I[1],P[2]-I[2]];let B=zt([G[1]*E[2]-G[2]*E[1],G[2]*E[0]-G[0]*E[2],G[0]*E[1]-G[1]*E[0]]);return U[0]*B[0]+(Math.max(0,d-.5)+.05)*B[1]+(U[2]-ve(d).cz)*B[2]<0&&(B=[-B[0],-B[1],-B[2]]),U[1]+=Ee,[U,B]})}const ce={x:.15,y:Ee+.47,halfWidth:.066,halfHeight:.02};function nn(e){const o=Ht(83);return Pt(e,u=>{const f=u%2===0?1:-1;let g=0,C=0;do g=o()*2-1,C=o()*2-1;while(Math.abs(C)>(1-g*g)**.7);const S=f*(ce.x+g*ce.halfWidth),n=ce.y+C*ce.halfHeight+.012*g,{rx:k,rz:H,cz:d,n:x}=ve(n-Ee),O=(1-Math.min(.999,Math.abs(S)/k)**x)**(1/x),v=d+H*O+.006;return[[S,n,v],zt([S/(k*k),0,H*O/(H*H)])]})}const an=-.72,on=1,rn=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${Ee.toFixed(3)};
const float HUG_CUT = ${an.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${ce.x.toFixed(3)}, ${ce.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${ce.halfWidth.toFixed(3)}, ${ce.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,sn=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,lt={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},ct={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},ut={yaw:0,pitch:0,roll:0,follow:1};function dt(e,o,u){const f=e.createShader(o);return f?(e.shaderSource(f,u),e.compileShader(f),e.getShaderParameter(f,e.COMPILE_STATUS)?f:null):null}const we=(e,o,u)=>Math.min(u,Math.max(o,e));function ln(e,{reduced:o,pointer:u,level:f,rig:g,mouth:C,density:S}){const n=e.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!n)return null;const k=dt(n,n.VERTEX_SHADER,rn),H=dt(n,n.FRAGMENT_SHADER,sn),d=n.createProgram();if(!k||!H||!d||(n.attachShader(d,k),n.attachShader(d,H),n.linkProgram(d),!n.getProgramParameter(d,n.LINK_STATUS)))return null;n.useProgram(d);const x=S??(window.innerWidth<640?3e4:7e4),m=2400,O=18e3,v=3600,U=5e3,D=2*(v+U),y=x+m+O+D,P=x+m+O,I=tn(x),G=nn(m),E={pos:new Float32Array(y*3),nor:new Float32Array(y*3)};E.pos.set(I.pos),E.pos.set(G.pos,x*3),E.nor.set(I.nor),E.nor.set(G.nor,x*3);for(let i=x+m;i<P;i++)E.pos[i*3+1]=Ee+.86,E.nor[i*3+1]=1;const B=new Float32Array(y);B.fill(1,x,x+m),B.fill(2,x+m,P);const N=new Float32Array(y*3);for(let i=0;i<2;i++){const A=P+i*(v+U);for(let F=0;F<v+U;F++){const z=A+F,Y=F>=v;B[z]=Y?4:3,N[z*3]=Y?(F-v+Math.random())/U:Math.random(),N[z*3+1]=Math.random(),N[z*3+2]=i;const _=Math.random()*Math.PI*2;E.nor[z*3]=Math.cos(_),E.nor[z*3+1]=Math.sin(_)}}const w=new Float32Array(y*3),X=new Float32Array(y*3),c=new Float32Array(y*3),p=new Float32Array(y),j=new Float32Array(y*3);for(let i=0;i<y;i++){p[i]=14+Math.random()*26;for(let A=0;A<3;A++)j[i*3+A]=Math.random()}if(X.set(E.nor),o)w.set(E.pos);else for(let i=0;i<y*3;i++)w[i]=(Math.random()-.5)*6;const q=(i,A,F,z=3)=>{const Y=n.createBuffer(),_=n.getAttribLocation(d,i);return n.bindBuffer(n.ARRAY_BUFFER,Y),n.bufferData(n.ARRAY_BUFFER,A,F),n.enableVertexAttribArray(_),n.vertexAttribPointer(_,z,n.FLOAT,!1,0,0),Y},Z=q("aPos",w,n.DYNAMIC_DRAW);q("aNor",X,n.STATIC_DRAW),q("aSeed",j,n.STATIC_DRAW),q("aKind",B,n.STATIC_DRAW,1),q("aArm",N,n.STATIC_DRAW);const R=i=>n.getUniformLocation(d,i),ae=R("uCenter"),be=R("uScale"),De=R("uSize"),K=R("uTime"),J=R("uBody"),ee=R("uHead"),oe=R("uRoll"),Re=R("uPointer"),Ue=R("uRipple"),Ie=R("uLevel"),Be=R("uMouth"),qe=R("uHaloStyle"),ue=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(R),We=R("uOcc"),Ce=R("uOccOn"),Ye=R("uHug"),a=R("uHugOn"),s=R("uHugFlow");let l=0;const r=R("uHugGain"),T=R("uPx"),L=R("uDpr"),M=R("uDensity"),b=Object.keys(lt),ge=b.map(i=>R(lt[i])),de=b.map(()=>0);n.disable(n.DEPTH_TEST),n.enable(n.BLEND),n.blendFunc(n.ONE,n.ONE_MINUS_SRC_ALPHA),n.clearColor(0,0,0,0);let he="idle",$={width:0,height:0,cx:0,cy:0,unit:100},ie=1,re=0,fe=0,ye=0,He=0,xe=1,ze=0,Pe=0,Ge=0,Ke=0,Xe=0,$e=100,tt=0,Me=0;const Ft=i=>{const A=Math.exp(-i*7),F=E.pos;for(let ne=0;ne<y;ne++){const Ne=p[ne]*i;for(let se=ne*3,Dt=se+3;se<Dt;se++){const rt=(c[se]+(F[se]-w[se])*Ne)*A;c[se]=rt,w[se]+=rt*i}}const z=Math.min(1,i*2.6);b.forEach((ne,Ne)=>{de[Ne]+=((he===ne?1:0)-de[Ne])*z});const Y=ct[he]??ut;fe+=(Y.yaw-fe)*z,ye+=(Y.pitch-ye)*z,He+=(Y.roll-He)*z,xe+=(Y.follow-xe)*z;const _=he==="voice"?we(f.current,0,1):0;Me+=(_-Me)*Math.min(1,i*(_>Me?20:6));const{x:V,y:te,on:Q}=u.current,pe=e.getBoundingClientRect(),W=(V-pe.left-$.cx)/$.unit,Le=-(te-pe.top-$.cy)/$.unit;if(Xe+=((Q?1:0)-Xe)*Math.min(1,i*5),Q){const ne=Math.min(1,i*12);Ge+=(W-Ge)*ne,Ke+=(Le-Ke)*ne}const it=Math.min(1,i*3);ze+=((Q?we(W/3.5,-1,1):0)-ze)*it,Pe+=((Q?we(-Le/3,-1,1):0)-Pe)*it,$e+=i},_t=()=>{const i=g==null?void 0:g.current;i&&($.cx=i.x,$.cy=i.y,$.unit=Math.max(1,i.u));const{width:A,height:F,cx:z,cy:Y,unit:_}=$;n.uniform2f(ae,z/A*2-1,1-Y/F*2),n.uniform2f(be,_*2/A,_*2/F),n.uniform1f(De,Math.max(1,_*.0052)*ie),n.uniform1f(T,1/_),n.uniform1f(L,ie),n.uniform1f(M,we((_/150)**.9,.16,1));const V=Q=>(Q-z)/_,te=Q=>-(Q-Y)/_;if(!i){for(const Q of ue)n.uniform4f(Q,0,0,0,0);n.uniform2f(Ce,0,0),n.uniform3f(a,0,0,0),n.uniform3f(s,0,0,14/_);return}["r","l"].forEach((Q,pe)=>{const W=Le=>i[Q+Le]??0;n.uniform4f(ue[pe],V(W("Hx")),te(W("Hy")),W("Reach"),W("Bend")),n.uniform4f(ue[2+pe],V(W("Ex")),te(W("Ey")),W("Line"),W("Ring")),n.uniform4f(ue[4+pe],W("Dust"),W("Warm"),W("Occlude"),0),n.uniform4f(ue[6+pe],V(W("RectL")),te(W("RectT")),V(W("RectR")),te(W("RectB")))}),n.uniform4f(We,V(i.occL),te(i.occT),V(i.occR),te(i.occB)),n.uniform2f(Ce,i.occOn,i.occInset/_),n.uniform4f(Ye,V(i.hugL),te(i.hugT),V(i.hugR),te(i.hugB)),n.uniform3f(a,i.hug,i.hugScan,te(i.hugScanY)),n.uniform3f(s,i.hugFlow??0,l,(i.hugRad??14)/_),n.uniform1f(r,on)},Se=()=>{if(!$.width)return;n.clear(n.COLOR_BUFFER_BIT),_t(),n.uniform1f(K,re);const i=g==null?void 0:g.current;n.uniform2f(ee,fe+ze*.5*xe+((i==null?void 0:i.yaw)??0),ye+Pe*.24*xe+((i==null?void 0:i.pitch)??0)),n.uniform2f(J,ze*.12*xe+Math.sin(re*.4)*.05,Pe*.05*xe+Math.sin(re*.31)*.02),n.uniform1f(oe,He+((i==null?void 0:i.roll)??0)),n.uniform1f(Ie,Me);const A=C==null?void 0:C.current;n.uniform2f(Be,A?we(A.open,0,1):-1,A?A.wide:1),n.uniform3f(Re,Ge,Ke,Xe),n.uniform2f(Ue,$e,tt),ge.forEach((F,z)=>n.uniform1f(F,de[z])),n.bindBuffer(n.ARRAY_BUFFER,Z),n.bufferSubData(n.ARRAY_BUFFER,0,w),n.drawArrays(n.POINTS,0,y)};let ke=0,Ve=0;const nt=i=>{var F;const A=Math.min(.033,(i-Ve)/1e3);Ve=i,re+=A,l+=A*we(((F=g==null?void 0:g.current)==null?void 0:F.hugFlow)??0,0,1),Ft(A),Se(),ke=requestAnimationFrame(nt)},Ot=()=>{ke||o||(Ve=performance.now(),ke=requestAnimationFrame(nt))},at=()=>{cancelAnimationFrame(ke),ke=0},ot=new IntersectionObserver(([i])=>i.isIntersecting?Ot():at());return ot.observe(e),{setState(i){if(he=i,!o)return;b.forEach((F,z)=>de[z]=i===F?1:0);const A=ct[i]??ut;fe=A.yaw,ye=A.pitch,He=A.roll,Se()},setHaloStyle(i){n.uniform1f(qe,i),o&&Se()},ripple(i){o||($e=0,tt=i)},refresh(){Se()},pulse(){if(o)return;const i=E.nor;for(let A=0;A<y;A++){const F=.5+Math.random()*1.1;for(let z=A*3,Y=z+3;z<Y;z++)c[z]+=i[z]*F}},setFrame(i,A,F,z,Y){ie=Math.min(window.devicePixelRatio||1,2);const _=Math.max(1,Math.round(i*ie)),V=Math.max(1,Math.round(A*ie));(e.width!==_||e.height!==V)&&(e.width=_,e.height=V,n.viewport(0,0,_,V)),$={width:i,height:A,cx:F,cy:z,unit:Y},o&&Se()},destroy(){at(),ot.disconnect()}}}const Mt="(prefers-reduced-motion: reduce)";function cn(e){const o=window.matchMedia(Mt);return o.addEventListener("change",e),()=>o.removeEventListener("change",e)}function un(){return h.useSyncExternalStore(cn,()=>window.matchMedia(Mt).matches,()=>!1)}const dn=2.25;function hn({state:e="idle",level:o,followCursor:u=!0,className:f,density:g}){const C=h.useRef(null),S=h.useRef(null),n=h.useRef(null),k=h.useRef({x:0,y:0,on:!1}),H=h.useRef(0),d=un();h.useEffect(()=>{const m=C.current,O=S.current;if(!m||!O)return;const v=ln(m,{reduced:d,pointer:k,level:H,density:g});if(!v)return;n.current=v,v.setState(e);const U=()=>{const y=m.getBoundingClientRect(),P=O.getBoundingClientRect();!y.width||!y.height||v.setFrame(y.width,y.height,P.left-y.left+P.width/2,P.top-y.top+P.height/2,P.height/dn)},D=new ResizeObserver(U);return D.observe(m),D.observe(O),U(),()=>{D.disconnect(),v.destroy(),n.current=null}},[d,g]),h.useEffect(()=>{var m;(m=n.current)==null||m.setState(e)},[e,d]),h.useEffect(()=>{if(e!=="voice"){H.current=0;return}if(o!==void 0){H.current=o;return}let m=0;const O=performance.now(),v=U=>{const D=(U-O)/1e3,y=Math.max(0,Math.sin(D*1.3))**.4,P=.5+.5*Math.sin(D*17+Math.sin(D*5.3)*2);H.current=.12+.55*y*P,m=requestAnimationFrame(v)};return m=requestAnimationFrame(v),()=>cancelAnimationFrame(m)},[e,o]);const x=u&&e==="idle";return h.useEffect(()=>{x||(k.current={...k.current,on:!1})},[x]),t.jsx("div",{className:`overflow-hidden bg-black ${f??"relative h-[560px] w-full"}`,onPointerMove:m=>{m.pointerType!=="touch"&&(k.current={x:m.clientX,y:m.clientY,on:x})},onPointerLeave:()=>{k.current={...k.current,on:!1}},children:t.jsxs("div",{className:"relative h-full w-full",children:[t.jsx("canvas",{ref:C,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),t.jsx("div",{className:"absolute inset-0 grid place-items-center",children:t.jsx("div",{ref:S,className:"h-[80%] w-full"})})]})})}const ht="ws-agent-thread",Lt=()=>new Date().toLocaleDateString("en-CA"),Nt="ws-jarvis-brief-day",fn=()=>{try{return localStorage.getItem(Nt)===Lt()}catch{return!0}},Te=()=>{var e;return((e=document.querySelector('meta[name="csrf-token"]'))==null?void 0:e.content)??""},le=()=>Math.random().toString(36).slice(2,10),Oe=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,ft="ws-jarvis-voice",pt=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform),mt=typeof navigator<"u"&&(/iPhone|iPad|iPod/.test(navigator.userAgent)||navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var bt;const gt=typeof window<"u"&&typeof window.MediaRecorder<"u"&&!!((bt=navigator.mediaDevices)!=null&&bt.getUserMedia),pn="Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.",mn="Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.",yt="I couldn't find a microphone on this device.",gn={off:"",asking:"Waiting for the microphone",listening:"Listening",transcribing:"Transcribing",blocked:"Microphone blocked"};async function xt(e,o){const u=await fetch(e,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Te(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(o)}),f=await u.json().catch(()=>({}));if(u.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!u.ok&&!f.reply)throw new Error(f.message||"Something went wrong. Try again.");return f}function yn(e){return e.slice(-14).map(o=>{if(o.from==="me")return{role:"user",content:o.text};const u=o.type==="action"?`[card: ${o.proposal.title}${o.proposal.lead?" · "+o.proposal.lead:""}${o.done?o.done.ok?" — confirmed and saved":" — cancelled":" — waiting for confirm"}]`:o.type==="draft"?`[email draft to ${o.draft.to_name||o.draft.lead}: ${o.draft.subject}]`:o.type==="brief"?o.sections.map(f=>f.title+": "+f.items.map(g=>g.title).join("; ")).join(`
`):"";return{role:"assistant",content:[o.text,u].filter(Boolean).join(`
`).slice(0,1500)}}).filter(o=>o.content.trim())}const xn={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function wn({config:e}){const[o,u]=h.useState(!1),[f,g]=h.useState(!1),[C,S]=h.useState(""),[n,k]=h.useState(!1),[H,d]=h.useState("idle"),[x,m]=h.useState(()=>{try{return JSON.parse(sessionStorage.getItem(ht)||"[]")}catch{return[]}}),O=h.useRef([]);O.current=x;const[v,U]=h.useState(()=>!fn());h.useEffect(()=>{document.documentElement.toggleAttribute("data-jarvis-brief",v)},[v]);const D=h.useRef(new Map),y=h.useRef(null),P=h.useRef(null),I=h.useRef(null),G=It(),[E,B]=h.useState(()=>{try{return localStorage.getItem(ft)==="1"}catch{return!1}}),[N,w]=h.useState("off"),X=N==="listening"||N==="asking",c=h.useRef(null),p=h.useRef(null),j=!!e.transcribeUrl&&gt&&(mt||!Oe),q=j||!!Oe,Z=h.useRef(null),R=h.useRef(!1),ae=h.useCallback(()=>{var a,s;(a=Z.current)==null||a.pause(),Z.current=null;try{(s=window.speechSynthesis)==null||s.cancel()}catch{}},[]),be=h.useCallback(async a=>{const s=a.replace(/\s+/g," ").trim().slice(0,900);if(!s)return;ae();const l=()=>d(r=>r==="speaking"?"idle":r);d("speaking");try{if(e.speakUrl&&e.voice){const L=await fetch(e.speakUrl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":Te(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:s})});if(L.status===200){const M=URL.createObjectURL(await L.blob()),b=new Audio(M);Z.current=b,b.onended=()=>{URL.revokeObjectURL(M),l()},b.onerror=l,await b.play();return}}if(!window.speechSynthesis){l();return}const r=new SpeechSynthesisUtterance(s);r.rate=1.04;const T=window.speechSynthesis.getVoices().find(L=>/en[-_]US/i.test(L.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(L.name));T&&(r.voice=T),r.onend=l,r.onerror=l,window.speechSynthesis.speak(r)}catch{l()}},[e.speakUrl,e.voice,ae]),De=()=>B(a=>{const s=!a;try{localStorage.setItem(ft,s?"1":"0")}catch{}return s||(ae(),d("idle")),s});h.useEffect(()=>{try{sessionStorage.setItem(ht,JSON.stringify(x.slice(-30)))}catch{}},[x]),h.useEffect(()=>{var a;(a=y.current)==null||a.scrollTo({top:y.current.scrollHeight,behavior:G?"auto":"smooth"})},[x,n,G]),h.useEffect(()=>{const a=l=>{(l.metaKey||l.ctrlKey)&&!l.shiftKey&&l.key.toLowerCase()==="j"?(l.preventDefault(),u(r=>!r)):l.key==="Escape"&&o&&u(!1)};window.addEventListener("keydown",a);const s=()=>u(!0);return window.addEventListener("ws-agent-open",s),()=>{window.removeEventListener("keydown",a),window.removeEventListener("ws-agent-open",s)}},[o]),h.useEffect(()=>{if(o){g(!0);try{localStorage.setItem("ws-jarvis-met","1")}catch{}requestAnimationFrame(()=>{var a;return(a=P.current)==null?void 0:a.focus()})}else ae(),oe(!0)},[o,ae]);const K=(a,s)=>{I.current&&clearTimeout(I.current),d(a),I.current=setTimeout(()=>d("idle"),s)},J=async(a,s="ask")=>{if(n)return;const l=a.trim();if(!(s==="ask"&&!l)){m(r=>[...r,{id:le(),from:"me",text:s==="brief"?v?"Today's brief":"What needs my attention?":l}]),S(""),k(!0),I.current&&clearTimeout(I.current),d(s==="brief"||/attention|brief|focus|today|priorit/i.test(l)?"analyse":/email|draft|write/i.test(l)?"review":"thinking");try{const r=s==="brief"?await xt(e.briefUrl,{}):await xt(e.askUrl,{message:l,history:yn(O.current),page:{path:location.pathname,title:document.title}}),T={id:le(),from:"agent",text:String(r.reply||"")};if(r.type==="agent"){const M=(Array.isArray(r.cards)?r.cards:[]).map(b=>b.type==="action"&&b.proposal?{id:le(),from:"agent",type:"action",text:"",proposal:b.proposal,group:T.id}:b.type==="draft"&&b.draft?{id:le(),from:"agent",type:"draft",text:"",draft:b.draft}:{id:le(),from:"agent",type:"brief",text:"",sections:b.sections||[]});m(b=>[...b,{...T,type:"answer",steps:Array.isArray(r.steps)?r.steps:[]},...M]),(E||R.current)&&T.text?be(T.text):K("speaking",2400),R.current=!1;return}const L=r.type==="brief"?{...T,type:"brief",sections:r.sections||[]}:r.type==="draft"?{...T,type:"draft",draft:r.draft}:r.type==="task"?{...T,type:"task",task:r.task}:r.type==="action"&&r.proposal?{...T,type:"action",proposal:r.proposal}:{...T,type:r.type==="error"?"error":"answer"};m(M=>[...M,L]),(E||R.current)&&r.type!=="error"&&L.text?be(L.text):K(r.type==="error"?"error":"speaking",r.type==="error"?2600:2400),R.current=!1}catch(r){m(T=>[...T,{id:le(),from:"agent",type:"error",text:r instanceof Error?r.message:"Something went wrong."}]),K("error",2600)}finally{k(!1)}}};h.useEffect(()=>{if(!(!o||!v)){try{localStorage.setItem(Nt,Lt())}catch{}U(!1),J("","brief")}},[o]);const ee=(a,s="error")=>m(l=>[...l,{id:le(),from:"agent",type:s,text:a}]),oe=(a=!1)=>{var l;const s=p.current;if(s){if(s.timers.forEach(r=>clearTimeout(r)),a&&(s.rec.ondataavailable=null),s.rec.state!=="inactive")try{s.rec.stop()}catch{}s.stream.getTracks().forEach(r=>r.stop()),(l=s.ctx)==null||l.close().catch(()=>{}),p.current=null,a&&(w("off"),d("idle"))}if(c.current){const r=c.current;c.current=null;try{a?r.abort():r.stop()}catch{}a&&(w("off"),d("idle"))}},Re=()=>{oe(!0),w("blocked"),ee(mt?pn:mn),K("error",2600),setTimeout(()=>w(a=>a==="blocked"?"off":a),6e3)},Ue=async a=>{if(!a.size){w("off"),d("idle");return}w("transcribing"),d("thinking");try{const s=new FormData,l=a.type.includes("webm")?"webm":a.type.includes("ogg")?"ogg":"m4a";s.append("audio",a,"jarvis."+l),s.append("language",(navigator.language||"en").slice(0,2));const r=await fetch(e.transcribeUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","X-CSRF-TOKEN":Te(),"X-Requested-With":"XMLHttpRequest"},body:s}),T=await r.json().catch(()=>({}));if(w("off"),!r.ok){ee(T.message||"I couldn't make out the recording. Try again, or type it."),K("error",2600);return}const L=String(T.text||"").trim();if(!L){ee("I didn't catch anything. Tap the mic and try again, a little closer.","answer"),d("idle");return}R.current=!0,J(L)}catch{w("off"),ee("I couldn't reach the server to transcribe that. Check the connection and try again."),K("error",2600)}},Ie=async()=>{w("asking"),d("voice");let a;try{a=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:!0,noiseSuppression:!0}})}catch(M){const b=M==null?void 0:M.name;b==="NotAllowedError"||b==="SecurityError"?Re():(w("off"),ee(b==="NotFoundError"?yt:"The microphone didn't start. Close other apps using it and try again."),K("error",2600));return}const s=["audio/mp4","audio/webm;codecs=opus","audio/webm","audio/ogg"].find(M=>{var b;return(b=MediaRecorder.isTypeSupported)==null?void 0:b.call(MediaRecorder,M)});let l;try{l=s?new MediaRecorder(a,{mimeType:s}):new MediaRecorder(a)}catch{a.getTracks().forEach(M=>M.stop()),w("off"),ee("This browser can't record audio. Type your message instead."),K("error",2600);return}const r=[];l.ondataavailable=M=>{var b;(b=M.data)!=null&&b.size&&r.push(M.data)},l.onstop=()=>{l.ondataavailable&&Ue(new Blob(r,{type:l.mimeType||s||"audio/mp4"}))};const T=[window.setTimeout(()=>oe(),3e4)],L={rec:l,stream:a,timers:T};p.current=L;try{const M=window.AudioContext||window.webkitAudioContext,b=new M;L.ctx=b;const ge=b.createAnalyser();ge.fftSize=1024,b.createMediaStreamSource(a).connect(ge);const de=new Uint8Array(ge.fftSize);let he=!1,$=0;const ie=()=>{if(p.current!==L)return;ge.getByteTimeDomainData(de);let re=0;for(const ye of de)re=Math.max(re,Math.abs(ye-128));const fe=performance.now();if(re>18)he=!0,$=fe;else if(he&&fe-$>1600){oe();return}T.push(window.setTimeout(ie,120))};$=performance.now(),ie()}catch{}l.start(),w("listening")},Be=()=>{if(N==="transcribing"||N==="asking")return;if(X){oe();return}if(ae(),j){Ie();return}if(!Oe)return;const a=new Oe;a.lang=navigator.language||"en-US",a.interimResults=!0,a.continuous=!1;let s="",l=!1;a.onresult=r=>{s=Array.from(r.results).map(T=>{var L;return((L=T[0])==null?void 0:L.transcript)??""}).join(" ").trim(),S(s)},a.onerror=r=>{if(l=!0,c.current=null,r.error==="not-allowed"||r.error==="service-not-allowed"){Re();return}w("off"),d("idle"),r.error==="audio-capture"?ee(yt):r.error==="network"&&ee("Speech recognition needs a connection. Try again, or type it.")},a.onend=()=>{c.current=null,!l&&(w("off"),s?(R.current=!0,J(s)):d("idle"))},c.current=a,w("listening"),d("voice"),window.setTimeout(()=>{c.current===a&&!s&&(l=!0,oe(!0),ee(e.transcribeUrl&&gt?"I didn't hear anything. Tap the mic and try again.":"Voice input isn't responding in this browser. Type your message instead.","answer"))},12e3);try{a.start()}catch{c.current=null,w("off"),d("idle")}},qe=a=>{S(a),!n&&(I.current&&clearTimeout(I.current),d(a.trim()?"listening":"idle"))},ue=async(a,s)=>{var l;if(!e.actUrl)return"Changes aren't available here.";d("thinking");try{const r=await fetch(e.actUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Te(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({action:a.proposal.action,organization_id:a.proposal.organization_id,fields:s})}),T=await r.json().catch(()=>({}));return r.ok?(m(L=>L.map(M=>M.id===a.id?{...M,done:{ok:!0,message:T.message,url:T.url}}:M)),K("speaking",1800),E&&be(T.message),null):(K("error",2400),(T.errors?(l=Object.values(T.errors)[0])==null?void 0:l[0]:null)||T.message||"That didn't save. Check the details and try again.")}catch{return K("error",2400),"I couldn't reach the CRM. Check the connection and try again."}},We=async a=>{try{if(!(await fetch(e.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Te(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:a.task.title,due:a.task.due,organization_id:a.task.organization_id})})).ok)throw new Error;m(l=>l.map(r=>r.id===a.id?{...r,done:"added"}:r)),K("speaking",1200)}catch{m(s=>[...s,{id:le(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),K("error",2600)}},Ce=a=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(a.lead_url,location.origin).pathname,to:a.to,subject:a.subject,body:a.body}))}catch{}location.assign(a.lead_url+"#agent-draft")},Ye=[{label:"What needs my attention?",act:()=>J("","brief")},{label:"Draft a follow-up email…",act:()=>{var a;S("Draft a follow-up email to "),(a=P.current)==null||a.focus()}},{label:"Which deals went quiet?",act:()=>J("Which deals went quiet this week?")},...e.aiReady?[{label:"Revive my hottest quiet deals",act:()=>J("Find my 3 hottest deals that went quiet, draft a follow-up for each, and set a follow-up task for Friday.")}]:[],{label:"Log a call…",act:()=>{var a;S("Log a call with "),(a=P.current)==null||a.focus()}},{label:"Remind me to…",act:()=>{var a;S("Remind me tomorrow to "),(a=P.current)==null||a.focus()}}];return t.jsxs(t.Fragment,{children:[t.jsx(Bt,{children:!o&&t.jsxs(st.button,{type:"button",className:"ws-agent-fab",onClick:()=>u(!0),"aria-label":`Open Jarvis (${pt?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${pt?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[t.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),t.jsx(Wt,{size:18,strokeWidth:1.8,"aria-hidden":"true"}),v&&t.jsx("span",{className:"ws-agent-new","aria-label":"Today's brief is ready"})]},"agent-fab")}),f&&t.jsxs(st.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!o,initial:!1,animate:o?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:o?"visible":"hidden"},children:[t.jsxs("div",{className:"ws-agent-stage",children:[o&&t.jsx(hn,{state:H,density:16e3,className:"absolute inset-0"}),t.jsxs("header",{className:"ws-agent-head",children:[t.jsxs("div",{children:[t.jsx("b",{children:"Jarvis"}),t.jsxs("span",{"aria-live":"polite",children:[t.jsx("i",{className:"ws-agent-dot is-"+(N==="blocked"?"error":H)}),gn[N]||(xn[H]??"Working")]})]}),t.jsxs("div",{className:"ws-agent-headbtns",children:[t.jsx("button",{type:"button",onClick:De,"aria-pressed":E,"aria-label":E?"Stop reading replies aloud":"Read replies aloud",title:E?"Voice on":"Voice off",children:E?t.jsx(Jt,{size:16}):t.jsx(Qt,{size:16})}),t.jsx("button",{type:"button",onClick:()=>u(!1),"aria-label":"Close Jarvis",children:t.jsx(St,{size:16})})]})]})]}),t.jsxs("div",{className:"ws-agent-thread",ref:y,children:[!x.length&&t.jsxs("div",{className:"ws-agent-hello",children:[t.jsxs("p",{children:[t.jsxs("b",{children:["Hi ",e.userName.split(" ")[0],", I'm Jarvis."]})," ",e.aiReady?`Give me whole jobs: "find my 3 hottest quiet deals, draft follow-ups and set tasks for Friday." I look things up across your CRM, draft emails for you to review, and prepare changes you confirm. I know which page you're on, and I remember your preferences.`:`I can tell you what needs attention, answer questions like "which deals went quiet this week?", summarize a lead's history, draft emails for you to review, and set up changes that you confirm.`]}),!e.aiReady&&t.jsx("p",{className:"ws-agent-note",children:"Briefings, data questions and changes work now. Email drafts and smarter understanding need the AI model turned on in Settings → BlackSync AI."}),q&&t.jsx("p",{className:"ws-agent-note",children:"Tap the mic to talk to me; turn on the speaker to hear replies."}),t.jsx("p",{className:"ws-agent-note",children:"Nothing is saved until you press Confirm. I never send, delete or spend anything."})]}),x.map(a=>t.jsx("div",{className:"ws-agent-msg is-"+a.from+("type"in a?" is-"+a.type:""),children:a.from==="me"?t.jsx("p",{children:a.text}):t.jsx(vn,{message:a,onDraft:s=>J(`Draft a follow-up email to ${s}`),onOpenDraft:Ce,onAddTask:We,onSkipTask:s=>m(l=>l.map(r=>r.id===s?{...r,done:"skipped"}:r)),onConfirm:ue,onPrompt:s=>J(s),pending:x.filter(s=>s.from==="agent"&&s.type==="action"&&s.group===a.id&&!s.done).length,onConfirmAll:async()=>{var s;for(const l of O.current)l.from==="agent"&&l.type==="action"&&l.group===a.id&&!l.done&&await((s=D.current.get(l.id))==null?void 0:s())},register:(s,l)=>{l?D.current.set(s,l):D.current.delete(s)},onCancel:s=>m(l=>l.map(r=>r.id===s?{...r,done:{ok:!1,message:"Cancelled. Nothing was changed."}}:r))})},a.id)),n&&t.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[t.jsx("span",{}),t.jsx("span",{}),t.jsx("span",{})]})]}),t.jsxs("div",{className:"ws-agent-chips",children:[Ye.map(a=>t.jsx("button",{type:"button",onClick:a.act,disabled:n,children:a.label},a.label)),!!x.length&&t.jsx("button",{type:"button",onClick:()=>{m([]),d("idle")},disabled:n,children:"Clear"})]}),t.jsxs("form",{className:"ws-agent-input",onSubmit:a=>{a.preventDefault(),J(C)},children:[t.jsx("textarea",{ref:P,rows:1,value:C,maxLength:2e3,placeholder:N==="listening"?"Listening… tap ■ when you're done":N==="transcribing"?"Turning that into text…":"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:a=>qe(a.target.value),onBlur:()=>{!n&&H==="listening"&&d("idle")},onKeyDown:a=>{a.key==="Enter"&&!a.shiftKey&&(a.preventDefault(),J(C))}}),q&&t.jsx("button",{type:"button",className:"ws-agent-mic"+(X?" is-on":"")+(N==="transcribing"?" is-busy":"")+(N==="blocked"?" is-blocked":""),onClick:Be,disabled:n||N==="transcribing","aria-pressed":X,"aria-label":X?"Stop listening":N==="blocked"?"Microphone blocked: tap to try again":"Talk to Jarvis",children:X?t.jsx(Vt,{size:14}):N==="blocked"?t.jsx(Kt,{size:16}):t.jsx(Xt,{size:16})}),t.jsx("button",{type:"submit",disabled:n||!C.trim(),"aria-label":"Send to Jarvis",children:t.jsx(qt,{size:16})})]})]})]})}function vn({message:e,onDraft:o,onOpenDraft:u,onAddTask:f,onSkipTask:g,onConfirm:C,onCancel:S,onPrompt:n,pending:k=0,onConfirmAll:H,register:d}){const[x,m]=h.useState(e.type==="draft"?e.draft.subject:""),[O,v]=h.useState(e.type==="draft"?e.draft.body:""),[U,D]=h.useState(!1),[y,P]=h.useState(()=>e.type==="action"?Object.fromEntries(e.proposal.fields.map(c=>[c.name,String(c.value??"")])):{}),[I,G]=h.useState(!1),[E,B]=h.useState(null),N=h.useRef(y);N.current=y;const w=h.useRef(!1),X=h.useCallback(async()=>{e.type!=="action"||e.done||w.current||e.proposal.fields.some(c=>c.required&&!String(N.current[c.name]??"").trim())||(w.current=!0,G(!0),B(null),B(await C(e,N.current)),w.current=!1,G(!1))},[e,C]);if(h.useEffect(()=>{if(!(e.type!=="action"||e.done||!d))return d(e.id,X),()=>d(e.id,null)},[e,d,X]),e.type==="action"){const c=e.proposal,p=c.fields.filter(j=>j.required&&!String(y[j.name]??"").trim()).map(j=>j.label);return e.done?t.jsxs("div",{className:"ws-agent-task",children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-taskcard"+(e.done.ok?" is-done":" is-cancelled"),children:[e.done.ok?t.jsx(Qe,{size:15}):t.jsx(St,{size:15}),t.jsxs("div",{children:[t.jsxs("b",{children:[c.title,c.lead?" · "+c.lead:""]}),t.jsx("small",{children:e.done.message})]})]}),e.done.ok&&e.done.url&&t.jsx("div",{className:"ws-agent-actions",children:t.jsxs("a",{className:"is-link",href:e.done.url,children:["Open",t.jsx(Je,{size:14})]})})]}):t.jsxs("form",{className:"ws-agent-act","data-group":e.group,onSubmit:j=>{j.preventDefault(),X()},children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-mail",children:[t.jsxs("div",{children:[t.jsx("span",{children:"Change"}),t.jsx("b",{children:c.title}),c.lead&&(c.lead_url?t.jsx("a",{href:c.lead_url,children:c.lead}):t.jsx("em",{children:c.lead}))]}),c.fields.map(j=>t.jsxs("label",{className:j.type==="textarea"?"is-wide":"",children:[t.jsxs("span",{children:[j.label,j.required?" *":""]}),j.type==="select"?t.jsx("select",{value:y[j.name]??"",onChange:q=>P(Z=>({...Z,[j.name]:q.target.value})),children:(j.options??[]).map(q=>t.jsx("option",{value:String(q.value),children:q.label},String(q.value)))}):j.type==="textarea"?t.jsx("textarea",{rows:3,value:y[j.name]??"",maxLength:5e3,onChange:q=>P(Z=>({...Z,[j.name]:q.target.value}))}):t.jsx("input",{type:j.type,inputMode:j.type==="number"?"decimal":void 0,min:j.type==="number"?0:void 0,step:j.type==="number"?"any":void 0,value:y[j.name]??"",maxLength:255,onChange:q=>P(Z=>({...Z,[j.name]:q.target.value}))})]},j.name))]}),E&&t.jsx("p",{className:"ws-agent-problem",role:"alert",children:E}),t.jsxs("div",{className:"ws-agent-actions",children:[t.jsx("button",{type:"submit",className:"is-primary",disabled:I||!!p.length,title:p.length?"Fill in: "+p.join(", "):void 0,children:I?"Saving…":"Confirm"}),t.jsx("button",{type:"button",onClick:()=>S(e.id),disabled:I,children:"Cancel"})]})]})}if(e.type==="brief")return t.jsxs("div",{className:"ws-agent-brief",children:[e.text&&t.jsx("p",{children:e.text}),e.sections.map(c=>t.jsxs("section",{children:[t.jsxs("h4",{children:[c.title," ",t.jsx("small",{children:c.items.length})]}),t.jsx("ul",{children:c.items.map((p,j)=>t.jsxs("li",{className:p.url?"":"is-plain",children:[p.url&&(!p.external||/^https?:\/\//i.test(p.url))?t.jsxs("a",{href:p.url,...p.external?{target:"_blank",rel:"noopener noreferrer nofollow"}:{},children:[t.jsx("b",{children:p.title}),t.jsx("small",{children:p.detail})]}):t.jsxs("div",{children:[t.jsx("b",{children:p.title}),t.jsx("small",{children:p.detail})]}),p.prompt?t.jsx("button",{type:"button",className:"ws-agent-do",onClick:()=>n(p.prompt),children:p.prompt_label||"Handle it"}):p.lead_id&&t.jsx("button",{type:"button",onClick:()=>o(p.title),title:"Draft a follow-up email",children:t.jsx(Yt,{size:13})}),p.url&&t.jsx(Je,{size:13,"aria-hidden":"true"})]},j))}),c.actions&&c.actions.length>0&&t.jsx("div",{className:"ws-agent-oneTap",children:c.actions.map(p=>t.jsx("button",{type:"button",onClick:()=>n(p.prompt),children:p.label},p.label))})]},c.key))]});if(e.type==="draft"){const c=e.draft;return t.jsxs("div",{className:"ws-agent-draft",children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-mail",children:[t.jsxs("div",{children:[t.jsx("span",{children:"To"}),c.to?t.jsx("b",{children:c.to_name?`${c.to_name} <${c.to}>`:c.to}):t.jsxs("em",{children:["No email on file for ",c.lead]})]}),t.jsxs("label",{children:[t.jsx("span",{children:"Subject"}),t.jsx("input",{value:x,onChange:p=>m(p.target.value),maxLength:255})]}),t.jsx("textarea",{value:O,onChange:p=>v(p.target.value),rows:8,"aria-label":"Email body"})]}),t.jsxs("div",{className:"ws-agent-actions",children:[t.jsxs("button",{type:"button",className:"is-primary",onClick:()=>u({...c,subject:x,body:O}),children:["Review & send from lead",t.jsx(Je,{size:14})]}),t.jsxs("button",{type:"button",onClick:()=>{var p;(p=navigator.clipboard)==null||p.writeText(`Subject: ${x}

${O}`),D(!0),setTimeout(()=>D(!1),1600)},children:[U?t.jsx(Qe,{size:14}):t.jsx(Gt,{size:14}),U?"Copied":"Copy"]})]})]})}if(e.type==="task"){const c=e.task;return t.jsxs("div",{className:"ws-agent-task",children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-taskcard",children:[t.jsx($t,{size:15}),t.jsxs("div",{children:[t.jsx("b",{children:c.title}),t.jsx("small",{children:[c.due?"Due "+new Date(c.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",c.lead].filter(Boolean).join(" · ")})]})]}),e.done?t.jsx("p",{className:"ws-agent-note",children:e.done==="added"?"Added to your tasks.":"Skipped."}):t.jsxs("div",{className:"ws-agent-actions",children:[t.jsx("button",{type:"button",className:"is-primary",onClick:()=>f(e),children:"Add task"}),t.jsx("button",{type:"button",onClick:()=>g(e.id),children:"Not now"})]})]})}return t.jsxs("div",{className:"ws-agent-answer",children:[e.type==="answer"&&e.steps&&e.steps.length>0&&t.jsxs("details",{className:"ws-agent-steps",children:[t.jsx("summary",{children:e.steps.length===1?e.steps[0]:`Did ${e.steps.length} things`}),t.jsx("ul",{children:e.steps.map((c,p)=>t.jsx("li",{children:c},p))})]}),t.jsx("p",{children:e.text}),k>1&&H&&t.jsxs("div",{className:"ws-agent-actions",children:[t.jsxs("button",{type:"button",className:"is-primary",onClick:H,children:[t.jsx(Qe,{size:14}),"Confirm all ",k]}),t.jsx("small",{className:"ws-agent-note",children:"Or check and confirm each card below."})]})]})}const wt=document.getElementById("ws-agent"),vt=document.getElementById("ws-agent-config");wt&&vt&&Ut.createRoot(wt).render(t.jsx(wn,{config:JSON.parse(vt.textContent||"{}")}));
